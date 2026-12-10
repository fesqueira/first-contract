<?php

use App\Services\Docx\Data\StoryType;
use App\Services\Docx\Fields\FieldGrouper;
use App\Services\Docx\Fields\FieldOccurrence;
use App\Services\Docx\Fields\ValueLocation;

function occurrence(int $row, array $values, StoryType $story = StoryType::Body): FieldOccurrence
{
    return new FieldOccurrence($row, $story, null, array_map(
        fn (string $value) => new ValueLocation($value, 'word/document.xml', $row, 0, mb_strlen($value), [0], true),
        $values,
    ));
}

it('groups occurrences with the same value in every document', function () {
    $fields = (new FieldGrouper)->group([
        occurrence(1, ['Riverside', 'Lakewood']),
        occurrence(2, ['March 9, 2026', 'May 11, 2026']),
        occurrence(5, ['Riverside', 'Lakewood']),
    ]);

    expect($fields)->toHaveCount(2)
        ->and($fields[0]->id)->toBe('F1')
        ->and($fields[0]->values)->toBe(['Riverside', 'Lakewood'])
        ->and(array_map(fn ($o) => $o->row, $fields[0]->occurrences))->toBe([1, 5])
        ->and($fields[1]->id)->toBe('F2');
});

it('ignores case, spacing, curly quotes and trailing punctuation', function () {
    $fields = (new FieldGrouper)->group([
        occurrence(1, ['Gulfstream  Services, Inc.', '“Palmetto” Co.']),
        occurrence(2, ['GULFSTREAM SERVICES, INC', '"PALMETTO" CO.']),
    ]);

    expect($fields)->toHaveCount(1);
});

it('takes the values as written and marks the occurrences in capitals', function () {
    $fields = (new FieldGrouper)->group([
        occurrence(3, ['GULFSTREAM MECHANICAL', 'PALMETTO DRYWALL']),
        occurrence(7, ['Gulfstream Mechanical', 'Palmetto Drywall']),
    ]);

    expect($fields[0]->values)->toBe(['Gulfstream Mechanical', 'Palmetto Drywall'])
        ->and(array_map(fn ($o) => $o->uppercase, $fields[0]->occurrences))->toBe([true, false]);
});

it('does not mark codes that are always in capitals', function () {
    $fields = (new FieldGrouper)->group([occurrence(1, ['NB-2026-031', 'NB-2026-047'])]);

    expect($fields[0]->occurrences[0]->uppercase)->toBeFalse();
});

it('keeps different values apart even when one document agrees', function () {
    $fields = (new FieldGrouper)->group([
        occurrence(1, ['Riverside', 'Lakewood']),
        occurrence(2, ['Riverside', 'Coastal']),
    ]);

    expect($fields)->toHaveCount(2);
});

it('keeps different spellings of a value apart', function () {
    $fields = (new FieldGrouper)->group([
        occurrence(1, ['March 9, 2026', 'May 11, 2026']),
        occurrence(2, ['03/09/2026', '05/11/2026']),
    ]);

    expect($fields)->toHaveCount(2);
});
