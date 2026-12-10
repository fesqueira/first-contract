<?php

use App\Services\Docx\Fields\PieceValueFinder;

function pieceValues(array $texts): array
{
    return array_map(
        fn (array $value) => array_map(fn (array $span, string $text) => mb_substr($text, $span[0], $span[1] - $span[0]), $value, $texts),
        (new PieceValueFinder)->find($texts),
    );
}

it('takes the whole piece when it is the value', function (array $texts) {
    expect(pieceValues($texts))->toBe([$texts]);
})->with([
    'shared words inside' => [['ten percent (10%)', 'five percent (5%)']],
    'shared company suffix' => [['Gulfstream Mechanical Services, Inc.', 'Summit Ridge Electric, Inc.']],
    'shared last word' => [['HVAC Work', 'Metal Framing and Drywall Work']],
    'amount in words' => [['Nine Hundred and 00/100 Dollars', 'Four Hundred and 00/100 Dollars']],
]);

it('leaves out a shared label', function () {
    expect(pieceValues(['Subcontract No. NB-2026-031-SC-022', 'Subcontract No. NB-2026-047-SC-005']))
        ->toBe([['NB-2026-031-SC-022', 'NB-2026-047-SC-005']]);
});

it('finds each value inside prose', function () {
    expect(pieceValues([
        'Work starts on April 20, 2026 and ends no later than January 15, 2027.',
        'Work starts on June 1, 2026 and ends no later than October 30, 2026.',
    ]))->toBe([
        ['April 20, 2026', 'June 1, 2026'],
        ['January 15, 2027.', 'October 30, 2026.'],
    ]);
});

it('finds nothing when the pieces are the same', function () {
    expect((new PieceValueFinder)->find(['Date:', 'Date:']))->toBe([]);
});
