<?php

use App\Services\Formats\InputParser;
use App\Services\Formats\ValueKind;

it('reads what a person types', function (ValueKind $kind, string $input, string $value) {
    expect((new InputParser)->parse($kind, $input)->value)->toBe($value);
})->with([
    [ValueKind::Money, '$638,000', '63800000'],
    [ValueKind::Money, '638000', '63800000'],
    [ValueKind::Money, '638,000.5', '63800050'],
    [ValueKind::Money, '$ 1,284,500.00', '128450000'],
    [ValueKind::Date, 'July 13, 2026', '2026-07-13'],
    [ValueKind::Date, 'Jul 13 2026', '2026-07-13'],
    [ValueKind::Date, '7/13/2026', '2026-07-13'],
    [ValueKind::Date, '2026-07-13', '2026-07-13'],
    [ValueKind::Percent, '5', '5'],
    [ValueKind::Percent, '5%', '5'],
    [ValueKind::Percent, '12.5 percent', '12.5'],
    [ValueKind::Percent, 'five percent', '5'],
    [ValueKind::Text, '  Bayside   Concrete Co. ', 'Bayside Concrete Co.'],
]);

it('refuses what it cannot read instead of guessing', function (ValueKind $kind, string $input) {
    expect((new InputParser)->parse($kind, $input))->toBeNull();
})->with([
    [ValueKind::Money, ''],
    [ValueKind::Money, 'six hundred'],
    [ValueKind::Money, '638.000,00'],
    [ValueKind::Money, '$63,80,000'],
    [ValueKind::Date, '13/07/2026'],
    [ValueKind::Date, 'February 30, 2026'],
    [ValueKind::Date, 'next Monday'],
    [ValueKind::Percent, 'a lot'],
]);
