<?php

use App\Services\Docx\Fields\PieceSplitter;
use App\Services\Docx\Fields\TextPiece;
use Tests\Support\ContractFixture;

function firstParagraph(array $runs)
{
    return ContractFixture::read([['runs' => $runs]])->body()->paragraphs[0];
}

it('gives one piece per run', function () {
    $pieces = (new PieceSplitter)->split(firstParagraph(['Name: ', 'Thomas J. Oyelaran']));

    expect($pieces)->toEqual([new TextPiece('Name:', 0, 5), new TextPiece('Thomas J. Oyelaran', 6, 24)]);
});

it('splits a run at tabs and drops pieces with no text', function () {
    $pieces = (new PieceSplitter)->split(firstParagraph(['NORTHGATE BUILDERS, INC.', "\t\tSubcontract No. NB-022 "]));

    expect(array_map(fn (TextPiece $p) => [$p->text, $p->start, $p->end], $pieces))->toBe([
        ['NORTHGATE BUILDERS, INC.', 0, 24],
        ['Subcontract No. NB-022', 26, 48],
    ]);
});
