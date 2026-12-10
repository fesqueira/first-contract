<?php

/*
 * T12 specification: find the values that change between aligned contracts and group repeated ones into fields.
 *
 * API under test
 *   (new FieldDetector)->detect(Alignment, list<DocxDocument>): FieldSet
 *   FieldSet->documents          list<string>            document names, in the order given
 *   FieldSet->fields             list<Field>             in the order of their first occurrence (header rows, body rows, footer rows)
 *   FieldSet->find(value, doc)   ?Field                  the field whose value in that document is `value` (case ignored)
 *   Field->id                    string                  "F1", "F2"…
 *   Field->values                list<string>            the value in each document, as written (not the capitalised copy)
 *   Field->occurrences           list<FieldOccurrence>
 *   FieldOccurrence->row         int                     index in Alignment->rows
 *   FieldOccurrence->story / heading                     from the row
 *   FieldOccurrence->locations   list<ValueLocation>     one per document
 *   FieldOccurrence->uppercase   bool                    the value written in capitals (signature block)
 *   ValueLocation                text, part, paragraph, start, end (characters in the paragraph text), runs, wholeRuns
 *
 * Rules
 *   1. Only values_differ rows are read. wording_differs rows (the scope description) are for the AI step (T13).
 *   2. When the paragraphs of a row split into the same number of pieces (runs, cut at tabs and line breaks),
 *      pieces are compared one by one and a differing piece is one value: run edges are value edges.
 *   3. A label every document shares at the start of the piece ("Project:", "Subcontract No.") is not part of the value.
 *   4. A piece that is mostly prose (two or more ordinary lowercase words besides the values), or paragraphs whose
 *      runs do not line up, are compared word by word and every differing place is a value.
 *   5. Occurrences with the same value in every document (case, spacing, curly quotes, trailing punctuation ignored)
 *      are one field. Other spellings of the same value ("March 9, 2026" / "03/09/2026") stay separate (T15 links them).
 */

use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Docx\Fields\FieldSet;
use App\Services\Docx\Fields\ValueLocation;
use Tests\Support\ContractFixture;

/** @param list<DocxDocument> $documents */
function detectFields(array $documents): FieldSet
{
    return (new FieldDetector)->detect((new ParagraphAligner)->align($documents), $documents);
}

/** Two contracts from one template, with the values given per document. */
function templateContracts(array $first, array $second, array $header = ["Northgate\tProject: %project%"], array $footer = ["%company%\tPage 1"]): array
{
    $build = function (array $v, string $name) use ($header, $footer) {
        $fill = fn (string $text) => preg_replace_callback('/%(\w+)%/', fn ($m) => $v[$m[1]], $text);

        return ContractFixture::read([
            'SUBCONTRACT AGREEMENT',
            ['runs' => ['This Subcontract is made as of ', $v['date'], ' between Northgate Builders, Inc. and ', $v['company'], '.']],
            ['table' => [['Project', $v['project']]]],
            'ARTICLE 1. SCOPE OF WORK',
            ['runs' => ['1.1 Subcontractor shall perform the work for ', $v['project'], '.']],
            '1.2 The Work shall be performed in accordance with the Contract Documents.',
            'ARTICLE 2. PAYMENT',
            ['runs' => ['2.1 Retainage shall be ', $v['retainage'], ' of each application.']],
            'IN WITNESS WHEREOF, the parties have signed this Subcontract.',
            'SUBCONTRACTOR:',
            mb_strtoupper($v['company']),
            'By: ______________________',
            ['runs' => ['Name: ', $v['signer']]],
            'Title: Authorized Representative',
        ], $name, array_map($fill, $header), array_map($fill, $footer));
    };

    return [$build($first, 'a.docx'), $build($second, 'b.docx')];
}

beforeEach(function () {
    $this->contracts = templateContracts(
        ['date' => 'March 9, 2026', 'company' => 'Gulfstream Mechanical Services, Inc.', 'project' => 'Riverside Medical', 'retainage' => 'ten percent (10%)', 'signer' => 'Thomas J. Oyelaran'],
        ['date' => 'May 11, 2026', 'company' => 'Palmetto Drywall & Framing Co.', 'project' => 'Lakewood Elementary', 'retainage' => 'five percent (5%)', 'signer' => 'Angela Brooks-Whitfield'],
    );
    $this->fields = detectFields($this->contracts);
});

it('finds one field per value, in order of first appearance', function () {
    expect($this->fields->documents)->toBe(['a.docx', 'b.docx'])
        ->and(array_map(fn ($f) => $f->values, $this->fields->fields))->toBe([
            ['Riverside Medical', 'Lakewood Elementary'],
            ['March 9, 2026', 'May 11, 2026'],
            ['Gulfstream Mechanical Services, Inc.', 'Palmetto Drywall & Framing Co.'],
            ['ten percent (10%)', 'five percent (5%)'],
            ['Thomas J. Oyelaran', 'Angela Brooks-Whitfield'],
        ])
        ->and(array_map(fn ($f) => $f->id, $this->fields->fields))->toBe(['F1', 'F2', 'F3', 'F4', 'F5']);
});

it('groups every place a value repeats, in header, body, table and footer', function () {
    $project = $this->fields->find('Riverside Medical');
    $company = $this->fields->find('Lakewood Elementary', 1);

    expect(array_map(fn ($o) => [$o->story->value, $o->heading], $project->occurrences))->toBe([
        ['header', null], ['body', null], ['body', 'SCOPE OF WORK'],
    ]);
    expect($this->fields->find('gulfstream mechanical services, inc.')->occurrences)->toHaveCount(3)
        ->and($company)->toBe($project);
});

it('marks the copy written in capitals and keeps the value as written', function () {
    $company = $this->fields->find('Gulfstream Mechanical Services, Inc.');

    expect(array_map(fn ($o) => [$o->heading, $o->uppercase], $company->occurrences))->toBe([
        [null, false], ['SIGNATURES', true], [null, false],
    ])->and($company->occurrences[1]->locations[0]->text)->toBe('GULFSTREAM MECHANICAL SERVICES, INC.');
});

it('locates each value in every document, down to the runs', function () {
    $date = $this->fields->find('March 9, 2026')->occurrences[0];

    expect($date->locations)->toEqual([
        new ValueLocation('March 9, 2026', 'word/document.xml', 1, 31, 44, [1], true),
        new ValueLocation('May 11, 2026', 'word/document.xml', 1, 31, 43, [1], true),
    ]);

    foreach ($this->fields->fields as $field) {
        foreach ($field->occurrences as $occurrence) {
            foreach ($occurrence->locations as $d => $location) {
                $story = $this->contracts[$d]->story($location->part);
                $text = $story->paragraphs[$location->paragraph]->text;
                expect(mb_substr($text, $location->start, $location->end - $location->start))->toBe($location->text);
            }
        }
    }
});

it('leaves a shared label out of a value that shares its run', function () {
    $header = $this->fields->find('Riverside Medical')->occurrences[0]->locations[0];
    $footer = $this->fields->find('Gulfstream Mechanical Services, Inc.')->occurrences[2]->locations[1];

    expect([$header->part, $header->text, $header->runs, $header->wholeRuns])->toBe(['word/header1.xml', 'Riverside Medical', [0], false])
        ->and([$footer->part, $footer->text, $footer->wholeRuns])->toBe(['word/footer1.xml', 'Palmetto Drywall & Framing Co.', false]);
});

it('finds values inside prose when the runs do not line up', function () {
    $documents = [
        ContractFixture::read(['Work starts on April 20, 2026 for Riverside Medical and ends on January 15, 2027.'], 'a.docx'),
        ContractFixture::read([['runs' => ['Work starts on ', 'June 1, 2026', ' for Lakewood Elementary and ends on ', 'October 30, 2026', '.']]], 'b.docx'),
    ];

    expect(array_map(fn ($f) => $f->values, detectFields($documents)->fields))->toBe([
        ['April 20, 2026', 'June 1, 2026'],
        ['Riverside Medical', 'Lakewood Elementary'],
        ['January 15, 2027.', 'October 30, 2026.'],
    ]);
});

it('does not read rows whose wording differs', function () {
    $documents = [
        ContractFixture::read(['ARTICLE 1. SCOPE', 'Heating, ventilation and air conditioning for Riverside.'], 'a.docx'),
        ContractFixture::read(['ARTICLE 1. SCOPE', 'Metal framing, drywall and acoustical ceilings for Lakewood.'], 'b.docx'),
    ];

    expect(detectFields($documents)->fields)->toBe([]);
});

it('needs the documents the alignment was made from', function () {
    $alignment = (new ParagraphAligner)->align($this->contracts);

    (new FieldDetector)->detect($alignment, [$this->contracts[0]]);
})->throws(InvalidArgumentException::class, 'Pass the documents the alignment was made from.');

it('serialises to JSON for the client', function () {
    $json = json_decode(json_encode($this->fields), true);

    expect(array_keys($json))->toBe(['documents', 'fields'])
        ->and(array_keys($json['fields'][0]))->toBe(['id', 'values', 'occurrences'])
        ->and(array_keys($json['fields'][0]['occurrences'][0]))->toBe(['row', 'story', 'heading', 'locations', 'uppercase'])
        ->and(array_keys($json['fields'][0]['occurrences'][0]['locations'][0]))->toBe(['text', 'part', 'paragraph', 'start', 'end', 'runs', 'wholeRuns'])
        ->and($json['fields'][0]['occurrences'][0]['story'])->toBe('header');
});
