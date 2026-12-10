<?php

use App\Services\Docx\Alignment\AlignmentItem;
use App\Services\Docx\Alignment\RowMerger;
use App\Services\Docx\Data\Paragraph;

function mergeItem(string $text): AlignmentItem
{
    return new AlignmentItem(new Paragraph(0, $text, [], '/w:document/w:body/w:p[1]'), $text, null);
}

/** Rows from document 0, one per text. */
function firstDocumentRows(string ...$texts): array
{
    return array_map(fn (string $text) => [mergeItem($text), null], $texts);
}

/** @return list<list<?string>> */
function rowTexts(array $rows): array
{
    return array_map(fn (array $row) => array_map(fn (?AlignmentItem $item) => $item?->text, $row), $rows);
}

function mergeRows(array $rows, array $itemTexts, array $steps): array
{
    return rowTexts((new RowMerger)->merge($rows, array_map(mergeItem(...), $itemTexts), $steps, 1, 2));
}

it('puts paired paragraphs into their rows', function () {
    expect(mergeRows(firstDocumentRows('A', 'B'), ['a', 'b'], [[0, 0], [1, 1]]))->toBe([['A', 'a'], ['B', 'b']]);
});

it('adds an unpaired paragraph as a new row after the pair before it', function () {
    expect(mergeRows(firstDocumentRows('A', 'C'), ['a', 'b', 'c'], [[0, 0], [null, 1], [1, 2]]))
        ->toBe([['A', 'a'], [null, 'b'], ['C', 'c']]);
});

it('keeps an unpaired row with an empty slot', function () {
    expect(mergeRows(firstDocumentRows('A', 'B', 'C'), ['a', 'c'], [[0, 0], [1, null], [2, 1]]))
        ->toBe([['A', 'a'], ['B', null], ['C', 'c']]);
});

it('pairs a lone row and a lone paragraph between the same two pairs', function () {
    expect(mergeRows(firstDocumentRows('A', 'scope one', 'C'), ['a', 'scope two', 'c'], [[0, 0], [1, null], [null, 1], [2, 2]]))
        ->toBe([['A', 'a'], ['scope one', 'scope two'], ['C', 'c']]);
});

it('treats the start and the end of the group as gap boundaries', function () {
    expect(mergeRows(firstDocumentRows('first', 'B'), ['other first', 'b'], [[0, null], [null, 0], [1, 1]]))
        ->toBe([['first', 'other first'], ['B', 'b']])
        ->and(mergeRows(firstDocumentRows('A', 'last'), ['a', 'other last'], [[0, 0], [1, null], [null, 1]]))
        ->toBe([['A', 'a'], ['last', 'other last']]);
});

it('does not pair when a gap holds different numbers of rows and paragraphs', function () {
    expect(mergeRows(firstDocumentRows('A', 'x'), ['a', 'y', 'z'], [[0, 0], [1, null], [null, 1], [null, 2]]))
        ->toBe([['A', 'a'], ['x', null], [null, 'y'], [null, 'z']]);
});

it('builds rows for a document with nothing to match yet', function () {
    expect(mergeRows([], ['a', 'b'], [[null, 0], [null, 1]]))->toBe([[null, 'a'], [null, 'b']]);
});

it('fills the slot of the document being added and keeps the others', function () {
    $rows = [[mergeItem('A'), mergeItem('a'), null]];
    $merged = (new RowMerger)->merge($rows, [mergeItem('α')], [[0, 0]], 2, 3);

    expect(rowTexts($merged))->toBe([['A', 'a', 'α']]);
});
