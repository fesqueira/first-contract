<?php

/*
 * T12 on the three real sample contracts: every value that changes is found, located down to
 * the runs, and repeated values are grouped. The scope description (wording_differs) is not
 * read here: it is the AI step (T13).
 */

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\DocxReader;
use App\Services\Docx\Fields\Field;
use App\Services\Docx\Fields\FieldDetector;

beforeEach(function () {
    $samples = app(SampleContracts::class);
    $this->documents = array_map(fn (string $name) => app(DocxReader::class)->read($samples->path($name)), $samples->names());
    $this->alignment = (new ParagraphAligner)->align($this->documents);
    $this->fields = (new FieldDetector)->detect($this->alignment, $this->documents);
});

/** Where a field appears, as "story · heading" strings. */
function placesOf(Field $field): array
{
    return array_map(fn ($o) => $o->story->value.($o->heading ? ' · '.$o->heading : '').($o->uppercase ? ' (capitals)' : ''), $field->occurrences);
}

it('finds the eighteen fields of the samples', function () {
    expect($this->fields->fields)->toHaveCount(18)
        ->and(array_sum(array_map(fn ($f) => count($f->occurrences), $this->fields->fields)))->toBe(29);
});

it('groups the subcontractor name across body, signatures and footer', function () {
    $field = $this->fields->find('Gulfstream Mechanical Services, Inc.');

    expect($field->values)->toBe(['Gulfstream Mechanical Services, Inc.', 'Palmetto Drywall & Framing Co.', 'Summit Ridge Electric, LLC'])
        ->and(placesOf($field))->toBe(['body', 'body · NOTICES', 'body · SIGNATURES (capitals)', 'footer']);
});

it('groups the project across header, table and scope', function () {
    $field = $this->fields->find('Lakewood Elementary School Addition', 1);

    expect(placesOf($field))->toBe(['header', 'body', 'body · SCOPE OF WORK'])
        ->and($field->occurrences[0]->locations[1]->part)->toBe('word/header1.xml')
        ->and($field->occurrences[0]->locations[1]->wholeRuns)->toBeFalse();
});

it('keeps the label out of the subcontract number in the header', function () {
    $field = $this->fields->find('NB-2026-031-SC-022');

    expect($field->values)->toBe(['NB-2026-031-SC-022', 'NB-2026-047-SC-005', 'NB-2026-031-SC-014'])
        ->and(placesOf($field))->toBe(['header', 'body']);
});

it('keeps the amount in words and in figures as two fields', function () {
    expect($this->fields->find('$956,200.00')->values[1])->toBe('$412,750.00')
        ->and($this->fields->find('Four Hundred Twelve Thousand Seven Hundred Fifty and 00/100 Dollars', 1))->not->toBeNull()
        ->and($this->fields->find('ten percent (10%)')->values)->toBe(['ten percent (10%)', 'five percent (5%)', 'ten percent (10%)']);
});

it('groups the two signature dates and keeps them apart from the written date', function () {
    expect(placesOf($this->fields->find('03/09/2026')))->toBe(['body · SIGNATURES', 'body · SIGNATURES'])
        ->and(placesOf($this->fields->find('March 9, 2026')))->toBe(['body']);
});

it('takes nothing from the scope description', function () {
    $scope = array_search(true, array_map(fn ($row) => str_starts_with($row->texts()[0] ?? '', 'Heating, ventilation'), $this->alignment->rows), true);

    foreach ($this->fields->fields as $field) {
        foreach ($field->occurrences as $occurrence) {
            expect($occurrence->row)->not->toBe($scope);
        }
    }
});

it('locates every value exactly, and body values fill whole runs', function () {
    foreach ($this->fields->fields as $field) {
        foreach ($field->occurrences as $occurrence) {
            foreach ($occurrence->locations as $d => $location) {
                $paragraph = $this->documents[$d]->story($location->part)->paragraphs[$location->paragraph];
                $runs = array_map(fn (int $i) => $paragraph->runs[$i]->text, $location->runs);

                expect(mb_substr($paragraph->text, $location->start, $location->end - $location->start))->toBe($location->text);
                if ($occurrence->story->value === 'body') {
                    expect($location->wholeRuns)->toBeTrue()->and(implode('', $runs))->toBe($location->text);
                }
            }
        }
    }
});
