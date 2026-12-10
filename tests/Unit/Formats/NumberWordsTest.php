<?php

use App\Services\Formats\NumberWords;

it('writes numbers in words', function (int $number, string $words) {
    expect(NumberWords::toWords($number))->toBe($words)
        ->and(NumberWords::toNumber($words))->toBe($number);
})->with([
    [0, 'zero'],
    [7, 'seven'],
    [13, 'thirteen'],
    [20, 'twenty'],
    [56, 'fifty-six'],
    [100, 'one hundred'],
    [101, 'one hundred one'],
    [1000, 'one thousand'],
    [1010, 'one thousand ten'],
    [412750, 'four hundred twelve thousand seven hundred fifty'],
    [638000, 'six hundred thirty-eight thousand'],
    [956200, 'nine hundred fifty-six thousand two hundred'],
    [1284500, 'one million two hundred eighty-four thousand five hundred'],
    [2000000001, 'two billion one'],
    [999999999999, 'nine hundred ninety-nine billion nine hundred ninety-nine million nine hundred ninety-nine thousand nine hundred ninety-nine'],
]);

it('reads back every number it writes', function () {
    foreach ([...range(0, 2100), 99999, 100001, 1000000, 123456789, 900000009] as $number) {
        expect(NumberWords::toNumber(NumberWords::toWords($number)))->toBe($number);
    }
});

it('reads words in any case and with spaces instead of hyphens', function () {
    expect(NumberWords::toNumber('Fifty-Six'))->toBe(56)
        ->and(NumberWords::toNumber('FIFTY SIX'))->toBe(56);
});

it('refuses words that are not a number written the standard way', function (string $words) {
    expect(NumberWords::toNumber($words))->toBeNull();
})->with(['', 'hundred one', 'five five', 'one hundred and one', 'twenty ten', 'ten hundred', 'one thousand thousand', 'fifty-six dollars', 'seven million million']);

it('refuses numbers it cannot write', function (int $number) {
    expect(fn () => NumberWords::toWords($number))->toThrow(InvalidArgumentException::class);
})->with([-1, 1_000_000_000_000]);
