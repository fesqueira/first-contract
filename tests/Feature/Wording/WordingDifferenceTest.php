<?php

/*
 * T17 specification: clauses worded differently between the contracts.
 *
 *   (new WordingDetector)->detect(Alignment, FormattedSet): list<WordingDifference>
 *   (new WordingCheck)->problems(differences, [row => variant index]): list<string>
 *
 * Rules
 *   1. Reworded clauses and clauses found in only some contracts are listed; per-contract prose (the scope
 *      description) is not.
 *   2. Each variant is one contract's paragraph, word for word, with the contracts that use it.
 *   3. The suggested standard is the most recent contract's wording, even when older contracts agree on another.
 *   4. No suggestion when the most recent contract cannot be told; a wording must be chosen for every clause.
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\DocxReader;
use App\Services\Wording\WordingCheck;
use App\Services\Wording\WordingDetector;
use App\Services\Wording\WordingDifference;
use Tests\Support\ContractFixture;
use Tests\Support\ContractPipeline;

const GOVERNING_LAW = '8.1 This Subcontract is governed by the laws of the State of Florida. Venue for any action shall be in Hillsborough County, Florida.';
const ARBITRATION = '8.1 This Subcontract is governed by the laws of the State of Florida. Any dispute shall be resolved by binding arbitration in Tampa, Florida.';
const SAFETY = '6.2 Subcontractor shall keep a written safety program on site and give a copy to Contractor before starting the Work.';

function wordedContract(string $date, string $company, string $law, bool $safety, string $name)
{
    return ContractFixture::read(array_values(array_filter([
        'SUBCONTRACT AGREEMENT',
        ['runs' => ['This Subcontract is entered into as of ', $date, ' (the “Effective Date”) by and between Northgate Builders, Inc. and ', $company, ' (“Subcontractor”).']],
        'ARTICLE 6. INDEMNIFICATION',
        '6.1 To the fullest extent permitted by law, Subcontractor shall indemnify, defend and hold harmless Contractor and Owner from all claims.',
        $safety ? SAFETY : null,
        'ARTICLE 8. GOVERNING LAW',
        $law,
    ])), $name);
}

function wordingOf(array $documents): array
{
    ['alignment' => $alignment, 'set' => $set] = ContractPipeline::analyse($documents);

    return (new WordingDetector)->detect($alignment, $set);
}

it('finds no wording differences in the samples: the scope description is a value', function () {
    $samples = app(SampleContracts::class);
    $documents = array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names());

    expect(wordingOf($documents))->toBe([]);
});

beforeEach(function () {
    $this->differences = wordingOf([
        wordedContract('March 9, 2026', 'Gulfstream Mechanical Services, Inc.', GOVERNING_LAW, false, 'gulfstream.docx'),
        wordedContract('May 11, 2026', 'Palmetto Drywall & Framing Co.', ARBITRATION, true, 'palmetto.docx'),
        wordedContract('March 2, 2026', 'Summit Ridge Electric, LLC', GOVERNING_LAW, false, 'summit.docx'),
    ]);
});

it('lists a reworded clause with each wording verbatim and the contracts using it', function () {
    $law = collect($this->differences)->firstWhere('heading', 'GOVERNING LAW');

    expect($law->kind)->toBe(WordingDifference::REWORDED)
        ->and(array_map(fn ($v) => [$v->text, $v->documents], $law->variants))->toBe([
            [ARBITRATION, [1]],
            [GOVERNING_LAW, [0, 2]],
        ])
        ->and($law->dates)->toBe(['2026-03-09', '2026-05-11', '2026-03-02']);
});

it('suggests the most recent contract’s wording, even against the majority', function () {
    $law = collect($this->differences)->firstWhere('heading', 'GOVERNING LAW');

    expect($law->suggested)->toBe(0)
        ->and($law->variants[$law->suggested]->text)->toBe(ARBITRATION);
});

it('lists a clause that only some contracts have', function () {
    $safety = collect($this->differences)->firstWhere('kind', WordingDifference::ADDED_OR_REMOVED);

    expect($safety->heading)->toBe('INDEMNIFICATION')
        ->and(array_map(fn ($v) => [$v->text, $v->documents], $safety->variants))->toBe([
            [SAFETY, [1]],
            [null, [0, 2]],
        ])
        ->and($safety->suggested)->toBe(0)
        ->and($this->differences)->toHaveCount(2);
});

it('suggests nothing when the most recent contract cannot be told', function () {
    $undated = fn (string $law, string $name) => ContractFixture::read(['SUBCONTRACT AGREEMENT', 'ARTICLE 8. GOVERNING LAW', $law], $name);

    $differences = wordingOf([$undated(GOVERNING_LAW, 'a.docx'), $undated(ARBITRATION, 'b.docx')]);

    expect($differences)->toHaveCount(1)
        ->and($differences[0]->suggested)->toBeNull()
        ->and(array_map(fn ($v) => $v->documents, $differences[0]->variants))->toBe([[0], [1]]);
});

it('needs a wording chosen for every clause that differs', function () {
    $check = new WordingCheck;
    $rows = array_map(fn ($d) => $d->row, $this->differences);

    expect($check->problems($this->differences, []))->toBe([
        'A clause in INDEMNIFICATION is worded differently in your contracts: choose the wording.',
        'A clause in GOVERNING LAW is worded differently in your contracts: choose the wording.',
    ])
        ->and($check->problems($this->differences, [$rows[0] => 0, $rows[1] => 1]))->toBe([])
        ->and($check->problems($this->differences, [$rows[0] => 0, $rows[1] => 5]))->toBe(['A clause in GOVERNING LAW: the wording chosen does not exist.']);
});

it('suggests nothing when two contracts share the latest date but word the clause differently', function () {
    $tied = wordingOf([
        wordedContract('March 9, 2026', 'Gulfstream Mechanical Services, Inc.', GOVERNING_LAW, false, 'a.docx'),
        wordedContract('May 11, 2026', 'Palmetto Drywall & Framing Co.', ARBITRATION, false, 'b.docx'),
        wordedContract('May 11, 2026', 'Summit Ridge Electric, LLC', GOVERNING_LAW, false, 'c.docx'),
    ]);
    $agreeing = wordingOf([
        wordedContract('March 9, 2026', 'Gulfstream Mechanical Services, Inc.', GOVERNING_LAW, false, 'a.docx'),
        wordedContract('May 11, 2026', 'Palmetto Drywall & Framing Co.', ARBITRATION, false, 'b.docx'),
        wordedContract('May 11, 2026', 'Summit Ridge Electric, LLC', ARBITRATION, false, 'c.docx'),
    ]);

    expect($tied[0]->suggested)->toBeNull()
        ->and($agreeing[0]->suggested)->toBe(0)
        ->and($agreeing[0]->variants[0]->text)->toBe(ARBITRATION);
});
