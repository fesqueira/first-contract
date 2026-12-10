<?php

use App\Services\Docx\Fields\ValueRegionFinder;

/** The text of every region in every document: list of regions, each a list of strings. */
function regionTexts(array $texts): array
{
    return array_map(
        fn (array $region) => array_map(fn (array $span, string $text) => mb_substr($text, $span[0], $span[1] - $span[0]), $region, $texts),
        (new ValueRegionFinder)->find($texts),
    );
}

it('finds nothing when the texts are the same', function () {
    expect((new ValueRegionFinder)->find(['Same words here.', 'Same words here.']))->toBe([]);
});

it('finds each differing place and where it sits in every text', function () {
    expect((new ValueRegionFinder)->find(['Pay Smith on Monday', 'Pay Brooks-Whitfield on Friday']))
        ->toBe([[[4, 9], [4, 20]], [[13, 19], [24, 30]]]);
});

it('merges what any document changes into one region per place', function () {
    expect(regionTexts([
        'sent to Daniel Whitaker today',
        'sent to Daniel Brown today',
        'sent to Angela Whitaker today',
    ]))->toBe([['Daniel Whitaker', 'Daniel Brown', 'Angela Whitaker']]);
});

it('joins two places split by one shared name-like word', function () {
    expect(regionTexts(['to Daniel R. Whitaker today', 'to Angela R. Brooks today']))
        ->toBe([['Daniel R. Whitaker', 'Angela R. Brooks']]);
});

it('keeps two places split by a connector apart', function () {
    expect(regionTexts(['Smith and Jones', 'Brown and Lee']))->toBe([['Smith', 'Brown'], ['Jones', 'Lee']]);
});

it('gives an empty span where a document has no value', function () {
    $regions = (new ValueRegionFinder)->find(['Suite 300, Tampa', 'Tampa']);

    expect($regions)->toBe([[[0, 10], [0, 0]]]);
});

it('keeps a shared word after a comma when it is part of the value', function (array $texts, array $expected) {
    expect(regionTexts($texts))->toBe([$expected]);
})->with([
    'year of a date' => [['as of March 9, 2026 by', 'as of May 11, 2026 by'], ['March 9, 2026', 'May 11, 2026']],
    'company suffix' => [['and Gulfstream Mechanical Services, Inc. (the', 'and Summit Ridge Electric, Inc. (the'], ['Gulfstream Mechanical Services, Inc.', 'Summit Ridge Electric, Inc.']],
]);

it('does not take ordinary words after a comma', function () {
    expect(regionTexts(['Smith, who signs', 'Brown, who signs']))->toBe([['Smith,', 'Brown,']]);
});

it('counts offsets in characters, not bytes', function () {
    expect((new ValueRegionFinder)->find(['“Ação” custa R$ 10', '“Ação” custa R$ 20']))
        ->toBe([[[16, 18], [16, 18]]]);
});
