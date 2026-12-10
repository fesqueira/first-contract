<?php

/*
 * T11 specification: align the paragraphs of several contracts and classify each row.
 *
 * API under test
 *   (new ParagraphAligner)->align(list<DocxDocument>): Alignment
 *   Alignment->documents      list<string>        document names, in the order given
 *   Alignment->rows           list<AlignedRow>    header rows, then body rows, then footer rows; each in the order of the first (reference) document
 *   AlignedRow->story         StoryType           body, header or footer
 *   AlignedRow->heading       ?string             title of the article the row sits in ("PAYMENT"); null before the first article and in headers/footers
 *   AlignedRow->paragraphs    list<?Paragraph>    one slot per document, null where the document has no matching paragraph
 *   AlignedRow->status        AlignmentStatus     identical | values_differ | wording_differs | only_in_some
 *   AlignedRow->similarity    float               lowest TextSimilarity between the paragraphs present
 *   AlignedRow->texts()       list<?string>
 *
 * Matching
 *   1. Articles are matched by heading title (number ignored), so inserted, removed or reordered articles still match.
 *   2. Inside an article (and before the first one), paragraphs are matched in order by text similarity (≥ 0.5).
 *   3. A lone unmatched paragraph between the same two matched neighbours is paired whatever its similarity
 *      (that is where per-contract text such as the scope description sits).
 *   4. Table paragraphs are matched by cell position (table, row, cell).
 *   5. Headers and footers are aligned on their own, matched by section and variant.
 *   6. Empty paragraphs are ignored. Every other paragraph lands in exactly one row.
 *   7. The signature block (from the paragraph starting "IN WITNESS WHEREOF" to the end of the body) is its own
 *      group, "SIGNATURES", always the last group of the body. Without that phrase it stays under the last article.
 *
 * Classification (text only, never formatting)
 *   - Text is compared after collapsing whitespace, straightening curly quotes and dropping a leading clause
 *     or article number ("4.1", "ARTICLE 5."), so renumbering alone is not a difference.
 *   - identical: same text in every document.
 *   - values_differ: every difference is value-like: it has a digit, $ or %; or it is made of capitalised
 *     words, number words or month names (connectors such as "and", "of", "&" allowed).
 *   - wording_differs: any other difference. A row with both kinds is wording_differs.
 *   - Per-contract prose such as the scope description is not recognised here: it stays wording_differs, the
 *     safe side. Telling it apart, finding constant values and mapping values to catalog codes is the AI step
 *     (T13, RAG over the analysis conditions), which runs on this alignment.
 *   - only_in_some: at least one document has no paragraph in the row.
 */

use App\Services\Docx\Alignment\AlignedRow;
use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Data\StoryType;
use Tests\Support\ContractFixture;

beforeEach(fn () => class_exists(ParagraphAligner::class) || $this->markTestSkipped('T11: paragraph alignment is not built yet.'));

/** A short contract with the same shape as the samples. */
function baseClauses(): array
{
    return [
        'SUBCONTRACT AGREEMENT',
        'HVAC Work',
        'This Subcontract is entered into as of March 9, 2026 by Northgate Builders, Inc. and Gulfstream Mechanical Services, Inc.',
        'ARTICLE 1. SCOPE OF WORK',
        '1.1 Subcontractor shall furnish all labor and materials for the Riverside Medical Office Building.',
        'Heating, ventilation and air conditioning systems, as shown on drawings M-001 through M-305.',
        '1.2 The Work shall be performed in accordance with the Contract Documents.',
        'ARTICLE 2. PAYMENT',
        '2.1 Progress payments shall be made less retainage of ten percent (10%) of each approved application.',
        '2.2 Final payment shall be made within thirty (30) days after final acceptance of the Project.',
        'ARTICLE 3. INSURANCE',
        '3.1 Subcontractor shall provide certificates of insurance before starting the Work.',
        'ARTICLE 4. GOVERNING LAW',
        '4.1 This Subcontract is governed by the laws of the State of Florida.',
    ];
}

/** baseClauses() with some paragraphs replaced: [old text => new text]. */
function clausesWith(array $replacements): array
{
    return array_map(fn (string $p) => $replacements[$p] ?? $p, baseClauses());
}

function contract(array $blocks, string $name = 'contract.docx', array $header = [], array $footer = [], ?array $firstPageHeader = null): DocxDocument
{
    return ContractFixture::read($blocks, $name, $header, $footer, $firstPageHeader);
}

function alignContracts(array ...$documents): Alignment
{
    return (new ParagraphAligner)->align(array_map(
        fn (array $blocks, int $i) => contract($blocks, 'contract-'.chr(65 + $i).'.docx'),
        $documents,
        array_keys($documents),
    ));
}

/** The row whose paragraph in document $document starts with $start. */
function rowStarting(Alignment $alignment, string $start, int $document = 0): AlignedRow
{
    foreach ($alignment->rows as $row) {
        if (str_starts_with($row->texts()[$document] ?? '', $start)) {
            return $row;
        }
    }
    throw new RuntimeException("No row starts with “{$start}” in document {$document}.");
}

/** @return array<string, string> first 30 characters of the reference text (or of the first present text) => status */
function statusesByText(Alignment $alignment): array
{
    $statuses = [];
    foreach ($alignment->rows as $row) {
        $text = current(array_filter($row->texts(), fn ($t) => $t !== null));
        $statuses[mb_substr($text, 0, 30)] = $row->status->value;
    }

    return $statuses;
}

describe('input', function () {
    it('needs at least two documents', function () {
        expect(fn () => (new ParagraphAligner)->align([contract(baseClauses())]))
            ->toThrow(InvalidArgumentException::class);
    });

    it('keeps the document names in the order given', function () {
        $alignment = (new ParagraphAligner)->align([contract(baseClauses(), 'b.docx'), contract(baseClauses(), 'a.docx')]);

        expect($alignment->documents)->toBe(['b.docx', 'a.docx']);
    });
});

describe('matching', function () {
    it('aligns identical documents row by row', function () {
        $alignment = alignContracts(baseClauses(), baseClauses(), baseClauses());

        expect($alignment->rows)->toHaveCount(count(baseClauses()))
            ->and(array_unique(array_map(fn ($row) => $row->status->value, $alignment->rows)))->toBe(['identical'])
            ->and(array_unique(array_map(fn ($row) => $row->similarity, $alignment->rows)))->toBe([1.0])
            ->and(array_map(fn ($row) => $row->texts()[0], $alignment->rows))->toBe(baseClauses());
    });

    it('records the article each row belongs to', function () {
        $alignment = alignContracts(baseClauses(), baseClauses());

        expect(rowStarting($alignment, 'HVAC Work')->heading)->toBeNull()
            ->and(rowStarting($alignment, 'ARTICLE 2. PAYMENT')->heading)->toBe('PAYMENT')
            ->and(rowStarting($alignment, '2.2 Final payment')->heading)->toBe('PAYMENT')
            ->and(rowStarting($alignment, '4.1 This Subcontract')->heading)->toBe('GOVERNING LAW')
            ->and(rowStarting($alignment, '4.1 This Subcontract')->story)->toBe(StoryType::Body);
    });

    it('ignores empty paragraphs and places every other paragraph in exactly one row', function () {
        $withGaps = baseClauses();
        array_splice($withGaps, 3, 0, ['']);
        array_splice($withGaps, 9, 0, ['', '']);
        $documents = [baseClauses(), $withGaps, array_merge(baseClauses(), ['5.1 An extra clause at the end.'])];

        $alignment = alignContracts(...$documents);

        foreach ($documents as $d => $blocks) {
            $placed = array_values(array_filter(array_map(fn ($row) => $row->texts()[$d], $alignment->rows), fn ($t) => $t !== null));
            expect($placed)->toBe(array_values(array_filter($blocks, fn ($t) => $t !== '')));
        }
    });

    it('marks a paragraph missing from some documents', function () {
        $removed = array_values(array_diff(baseClauses(), ['1.2 The Work shall be performed in accordance with the Contract Documents.']));
        $added = baseClauses();
        array_splice($added, 10, 0, ['2.3 Contractor may withhold payment for defective Work.']);

        $alignment = alignContracts(baseClauses(), $removed, $added);
        $missing = rowStarting($alignment, '1.2 The Work');
        $extra = rowStarting($alignment, '2.3 Contractor may withhold', 2);

        expect($missing->status)->toBe(AlignmentStatus::OnlyInSome)
            ->and($missing->texts()[1])->toBeNull()
            ->and($extra->status)->toBe(AlignmentStatus::OnlyInSome)
            ->and($extra->texts())->toBe([null, null, '2.3 Contractor may withhold payment for defective Work.'])
            ->and($extra->heading)->toBe('PAYMENT');
    });

    it('places a row that is missing from the reference after the row it follows', function () {
        $added = baseClauses();
        array_splice($added, 10, 0, ['2.3 Contractor may withhold payment for defective Work.']);

        $texts = array_map(fn ($row) => $row->texts()[1], alignContracts(baseClauses(), $added)->rows);

        expect(array_search('2.3 Contractor may withhold payment for defective Work.', $texts, true))
            ->toBe(array_search('2.2 Final payment shall be made within thirty (30) days after final acceptance of the Project.', $texts, true) + 1);
    });

    it('puts a paragraph shared by the other documents in one row', function () {
        $added = baseClauses();
        array_splice($added, 12, 0, ['3.2 Contractor and Owner shall be named as additional insureds.']);

        $row = rowStarting(alignContracts(baseClauses(), $added, $added), '3.2 Contractor and Owner', 1);

        expect($row->texts()[0])->toBeNull()
            ->and($row->texts()[1])->toBe($row->texts()[2])
            ->and($row->status)->toBe(AlignmentStatus::OnlyInSome);
    });

    it('matches articles by title when an article is inserted and the rest renumbered', function () {
        $renumbered = [
            ...array_slice(baseClauses(), 0, 10),
            'ARTICLE 3. ARBITRATION',
            '3.1 Disputes shall be settled by arbitration in Tampa, Florida.',
            'ARTICLE 4. INSURANCE',
            '4.1 Subcontractor shall provide certificates of insurance before starting the Work.',
            'ARTICLE 5. GOVERNING LAW',
            '5.1 This Subcontract is governed by the laws of the State of Florida.',
        ];

        $alignment = alignContracts(baseClauses(), $renumbered);
        $insurance = rowStarting($alignment, '3.1 Subcontractor shall provide');

        expect($insurance->texts()[1])->toBe('4.1 Subcontractor shall provide certificates of insurance before starting the Work.')
            ->and($insurance->heading)->toBe('INSURANCE')
            ->and($insurance->status)->toBe(AlignmentStatus::Identical)
            ->and(rowStarting($alignment, 'ARTICLE 3. INSURANCE')->status)->toBe(AlignmentStatus::Identical)
            ->and(rowStarting($alignment, 'ARTICLE 3. ARBITRATION', 1)->status)->toBe(AlignmentStatus::OnlyInSome)
            ->and(rowStarting($alignment, '3.1 Disputes', 1)->texts()[0])->toBeNull();
    });

    it('matches articles by title when they appear in a different order', function () {
        $reordered = [
            ...array_slice(baseClauses(), 0, 10),
            'ARTICLE 3. GOVERNING LAW',
            '3.1 This Subcontract is governed by the laws of the State of Florida.',
            'ARTICLE 4. INSURANCE',
            '4.1 Subcontractor shall provide certificates of insurance before starting the Work.',
        ];

        $alignment = alignContracts(baseClauses(), $reordered);

        expect(rowStarting($alignment, '4.1 This Subcontract')->texts()[1])->toBe('3.1 This Subcontract is governed by the laws of the State of Florida.')
            ->and(rowStarting($alignment, '3.1 Subcontractor')->texts()[1])->toStartWith('4.1 Subcontractor')
            ->and(array_map(fn ($row) => $row->texts()[0], $alignment->rows))->toBe(baseClauses());
    });

    it('aligns by similarity alone when the documents have no article headings', function () {
        $plain = ['Agreement between the parties.', 'The Contractor shall pay within ten (10) days.', 'Notices shall be in writing.'];
        $other = ['Agreement between the parties.', 'A new clause about cleanup of the site.', 'The Contractor shall pay within twenty (20) days.', 'Notices shall be in writing.'];

        $alignment = alignContracts($plain, $other);

        expect(rowStarting($alignment, 'The Contractor shall pay')->texts()[1])->toBe('The Contractor shall pay within twenty (20) days.')
            ->and(rowStarting($alignment, 'A new clause', 1)->status)->toBe(AlignmentStatus::OnlyInSome)
            ->and(rowStarting($alignment, 'Agreement')->heading)->toBeNull();
    });

    it('pairs a lone paragraph between matched neighbours even when it shares no words', function () {
        $scopes = [
            'Heating, ventilation and air conditioning systems, as shown on drawings M-001 through M-305.',
            'cold-formed metal stud framing, gypsum board partitions and ceilings.',
            'complete electrical systems for the four-story building.',
        ];
        $documents = array_map(
            fn (string $scope) => clausesWith(['Heating, ventilation and air conditioning systems, as shown on drawings M-001 through M-305.' => $scope]),
            $scopes,
        );

        $row = rowStarting(alignContracts(...$documents), 'Heating, ventilation');

        expect($row->texts())->toBe($scopes)
            ->and($row->similarity)->toBeLessThan(0.5);
    });

    it('does not force a pair when the gap holds a different number of paragraphs', function () {
        $a = [...array_slice(baseClauses(), 0, 10), 'ARTICLE 3. INSURANCE', 'Umbrella coverage is required.'];
        $b = [...array_slice(baseClauses(), 0, 10), 'ARTICLE 3. INSURANCE', 'Certificates go to the project manager.', 'Proof of workers compensation is needed.'];

        $alignment = alignContracts($a, $b);

        expect(rowStarting($alignment, 'Umbrella')->texts()[1])->toBeNull()
            ->and(rowStarting($alignment, 'Certificates go', 1)->texts()[0])->toBeNull()
            ->and(rowStarting($alignment, 'Proof of workers', 1)->texts()[0])->toBeNull();
    });

    it('matches table paragraphs by cell position', function () {
        $table = fn (string $project, string $number, array $extraRows = []) => [
            'SUBCONTRACT AGREEMENT',
            ['table' => [['Project', $project], ['Project Number', $number], ...$extraRows]],
            'ARTICLE 1. SCOPE OF WORK',
        ];

        $alignment = alignContracts(
            $table('Riverside Medical Office Building', 'NB-2026-031'),
            $table('Lakewood Elementary School Addition', 'NB-2026-047', [['Owner', 'Coastal County School Board']]),
        );

        expect(rowStarting($alignment, 'Riverside')->texts()[1])->toBe('Lakewood Elementary School Addition')
            ->and(rowStarting($alignment, 'Riverside')->status)->toBe(AlignmentStatus::ValuesDiffer)
            ->and(rowStarting($alignment, 'Project Number')->status)->toBe(AlignmentStatus::Identical)
            ->and(rowStarting($alignment, 'NB-2026-031')->texts()[1])->toBe('NB-2026-047')
            ->and(rowStarting($alignment, 'Owner', 1)->status)->toBe(AlignmentStatus::OnlyInSome)
            ->and(rowStarting($alignment, 'Coastal County', 1)->texts()[0])->toBeNull();
    });

    it('groups the signature block on its own and keeps it last, whatever the last article is', function () {
        $signature = fn (string $signer) => [
            'IN WITNESS WHEREOF, the parties have executed this Subcontract as of the Effective Date.',
            ['table' => [['CONTRACTOR:', 'SUBCONTRACTOR:'], ['Name: Daniel R. Whitaker', 'Name: '.$signer]]],
        ];
        $a = [...baseClauses(), ...$signature('Thomas J. Oyelaran')];
        $b = [...baseClauses(), 'ARTICLE 5. ARBITRATION', '5.1 Disputes shall be settled by arbitration in Tampa, Florida.', ...$signature('Angela Brooks-Whitfield')];

        $alignment = alignContracts($a, $b);
        $witness = rowStarting($alignment, 'IN WITNESS WHEREOF');
        $signer = rowStarting($alignment, 'Name: Thomas');
        $headings = array_map(fn ($row) => $row->heading, $alignment->rows);

        expect([$witness->heading, $witness->status])->toBe(['SIGNATURES', AlignmentStatus::Identical])
            ->and([$signer->heading, $signer->status, $signer->texts()[1]])->toBe(['SIGNATURES', AlignmentStatus::ValuesDiffer, 'Name: Angela Brooks-Whitfield'])
            ->and(rowStarting($alignment, '5.1 Disputes', 1)->heading)->toBe('ARBITRATION')
            ->and(array_slice($headings, -5))->toBe(array_fill(0, 5, 'SIGNATURES'))
            ->and(array_search('SIGNATURES', $headings, true))->toBeGreaterThan(array_search('ARBITRATION', $headings, true));
    });

    it('leaves signature lines under the last article when there is no “IN WITNESS WHEREOF”', function () {
        $blocks = [...baseClauses(), ['table' => [['CONTRACTOR:', 'SUBCONTRACTOR:']]]];

        expect(rowStarting(alignContracts($blocks, $blocks), 'CONTRACTOR:')->heading)->toBe('GOVERNING LAW');
    });

    it('aligns headers and footers separately from the body', function () {
        $a = contract(baseClauses(), 'a.docx', header: ['NORTHGATE BUILDERS, INC.', 'Subcontract No. NB-2026-031-SC-022'], footer: ['Gulfstream Mechanical Services, Inc.']);
        $b = contract(baseClauses(), 'b.docx', header: ['NORTHGATE BUILDERS, INC.', 'Subcontract No. NB-2026-047-SC-005'], footer: ['Palmetto Drywall & Framing Co.']);

        $alignment = (new ParagraphAligner)->align([$a, $b]);
        $headerRows = array_values(array_filter($alignment->rows, fn ($row) => $row->story === StoryType::Header));
        $footerRows = array_values(array_filter($alignment->rows, fn ($row) => $row->story === StoryType::Footer));

        expect(array_map(fn ($row) => [$row->texts(), $row->status, $row->heading], $headerRows))->toBe([
            [['NORTHGATE BUILDERS, INC.', 'NORTHGATE BUILDERS, INC.'], AlignmentStatus::Identical, null],
            [['Subcontract No. NB-2026-031-SC-022', 'Subcontract No. NB-2026-047-SC-005'], AlignmentStatus::ValuesDiffer, null],
        ])
            ->and($footerRows)->toHaveCount(1)
            ->and($footerRows[0]->status)->toBe(AlignmentStatus::ValuesDiffer);
    });

    it('marks a header variant that only some documents have', function () {
        $a = contract(baseClauses(), 'a.docx', header: ['NORTHGATE BUILDERS, INC.']);
        $b = contract(baseClauses(), 'b.docx', header: ['NORTHGATE BUILDERS, INC.'], firstPageHeader: ['CONFIDENTIAL DRAFT']);

        $row = rowStarting((new ParagraphAligner)->align([$a, $b]), 'CONFIDENTIAL DRAFT', 1);

        expect([$row->story, $row->status, $row->texts()[0]])->toBe([StoryType::Header, AlignmentStatus::OnlyInSome, null]);
    });
});

describe('classification', function () {
    it('classifies the differences between two documents', function (string $a, string $b, string $status) {
        $base = '2.2 Final payment shall be made within thirty (30) days after final acceptance of the Project.';

        expect(rowStarting(alignContracts(clausesWith([$base => $a]), clausesWith([$base => $b])), mb_substr($a, 0, 12))->status->value)->toBe($status);
    })->with([
        'retainage, number words and figures' => [
            'Retainage of ten percent (10%) shall be withheld from each payment.',
            'Retainage of five percent (5%) shall be withheld from each payment.',
            'values_differ',
        ],
        'amount in words and figures' => [
            'The sum of Nine Hundred Fifty-Six Thousand Two Hundred and 00/100 Dollars ($956,200.00) is payable.',
            'The sum of One Million Two Hundred Eighty-Four Thousand Five Hundred and 00/100 Dollars ($1,284,500.00) is payable.',
            'values_differ',
        ],
        'dates' => [
            'Work starts on April 20, 2026 and ends by January 15, 2027.',
            'Work starts on June 1, 2026 and ends by October 30, 2026.',
            'values_differ',
        ],
        'company names with & and connectors' => [
            'Notices go to Gulfstream Mechanical Services, Inc. at its office.',
            'Notices go to Palmetto Drywall & Framing Co. at its office.',
            'values_differ',
        ],
        'job titles' => [
            'Signed by its Chief Executive Officer on behalf of the company.',
            'Signed by its Managing Member on behalf of the company.',
            'values_differ',
        ],
        'a lowercase word changed' => [
            'Notice is due within seven (7) calendar days after the event.',
            'Notice is due within seven (7) business days after the event.',
            'wording_differs',
        ],
        'a phrase reworded' => [
            'Governing law: the Subcontract shall be governed by the laws of the State of Florida.',
            'Governing law: the Subcontract is governed by the laws of the State of Florida.',
            'wording_differs',
        ],
        'words added' => [
            'Subcontractor shall provide certificates of insurance.',
            'Subcontractor shall provide certificates of insurance naming Owner as additional insured.',
            'wording_differs',
        ],
        'a value and a wording change in the same paragraph' => [
            'Retainage of ten percent (10%) shall be withheld from each payment.',
            'Retainage of five percent (5%) may be withheld from each progress payment.',
            'wording_differs',
        ],
    ]);

    it('reports how similar a reworded paragraph is', function () {
        $alignment = alignContracts(baseClauses(), clausesWith([
            '3.1 Subcontractor shall provide certificates of insurance before starting the Work.' => '3.1 Subcontractor shall deliver certificates of insurance to Contractor before starting any Work.',
        ]));
        $row = rowStarting($alignment, '3.1 Subcontractor');

        expect($row->status)->toBe(AlignmentStatus::WordingDiffers)
            ->and($row->similarity)->toBeGreaterThan(0.5)->toBeLessThan(1.0);
    });

    it('leaves per-contract prose to the AI step, even when every document has its own', function () {
        $scope = 'Heating, ventilation and air conditioning systems, as shown on drawings M-001 through M-305.';
        $alignment = alignContracts(
            clausesWith([$scope => 'heating and cooling systems for the building.']),
            clausesWith([$scope => 'metal stud framing and gypsum board partitions.']),
            clausesWith([$scope => 'complete electrical systems for the four-story building.']),
        );

        expect(rowStarting($alignment, 'heating and cooling')->status)->toBe(AlignmentStatus::WordingDiffers);
    });

    it('treats a reworded paragraph that two of three documents share as wording', function () {
        $clause = '3.1 Subcontractor shall provide certificates of insurance before starting the Work.';
        $alignment = alignContracts(
            baseClauses(),
            baseClauses(),
            clausesWith([$clause => '3.1 Subcontractor shall deliver certificates of insurance to Contractor before starting any Work.']),
        );

        expect(rowStarting($alignment, '3.1 Subcontractor')->status)->toBe(AlignmentStatus::WordingDiffers);
    });

    it('treats lowercase text that differs between only two documents as wording', function () {
        $scope = 'Heating, ventilation and air conditioning systems, as shown on drawings M-001 through M-305.';
        $alignment = alignContracts(
            clausesWith([$scope => 'heating and cooling systems for the building.']),
            clausesWith([$scope => 'metal stud framing and gypsum board partitions.']),
        );

        expect(rowStarting($alignment, 'heating and cooling')->status)->toBe(AlignmentStatus::WordingDiffers);
    });

    it('compares text only, never formatting or run boundaries', function () {
        $plain = [...array_slice(baseClauses(), 0, 3), 'ARTICLE 1. SCOPE OF WORK', 'The Work is described in the drawings.'];
        $formatted = [...array_slice(baseClauses(), 0, 3), ['runs' => ['ARTICLE 1. ', 'SCOPE OF WORK'], 'bold' => [0, 1]], ['runs' => ['The Work is ', 'described', ' in the drawings.'], 'bold' => [1]]];

        $alignment = alignContracts($plain, $formatted);

        expect(statusesByText($alignment))->each->toBe('identical');
    });

    it('ignores spacing and curly quotes', function () {
        $alignment = alignContracts(
            clausesWith(['1.2 The Work shall be performed in accordance with the Contract Documents.' => '1.2 The “Work” shall be performed in accordance with the Contract Documents.']),
            clausesWith(['1.2 The Work shall be performed in accordance with the Contract Documents.' => '1.2  The "Work" shall be performed  in accordance with the Contract Documents. ']),
        );

        expect(rowStarting($alignment, '1.2 The')->status)->toBe(AlignmentStatus::Identical);
    });

    it('ignores renumbering of clauses', function () {
        $alignment = alignContracts(baseClauses(), clausesWith([
            '2.2 Final payment shall be made within thirty (30) days after final acceptance of the Project.' => '2.3 Final payment shall be made within thirty (30) days after final acceptance of the Project.',
        ]));

        expect(rowStarting($alignment, '2.2 Final payment')->status)->toBe(AlignmentStatus::Identical);
    });
});

describe('results', function () {
    it('finds rows by status', function () {
        $alignment = alignContracts(baseClauses(), clausesWith([
            '2.1 Progress payments shall be made less retainage of ten percent (10%) of each approved application.' => '2.1 Progress payments shall be made less retainage of five percent (5%) of each approved application.',
        ]));

        expect(array_map(fn ($row) => $row->texts()[0], $alignment->rowsWith(AlignmentStatus::ValuesDiffer)))
            ->toBe(['2.1 Progress payments shall be made less retainage of ten percent (10%) of each approved application.']);
    });

    it('serializes to JSON with statuses as strings', function () {
        $json = json_decode(json_encode(alignContracts(baseClauses(), baseClauses())), true);

        expect($json['documents'])->toBe(['contract-A.docx', 'contract-B.docx'])
            ->and($json['rows'][0])->toHaveKeys(['story', 'heading', 'paragraphs', 'status', 'similarity'])
            ->and($json['rows'][0]['status'])->toBe('identical')
            ->and($json['rows'][0]['story'])->toBe('body');
    });
});
