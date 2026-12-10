<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Alignment\ComparisonText;
use App\Services\Docx\Data\Paragraph;

/**
 * Finds the values in the paragraphs of an aligned row.
 *
 * When every paragraph splits into the same number of pieces (runs, cut at tabs), the
 * pieces are compared one by one: a template keeps each value in its own run, so run
 * edges are value edges. Otherwise the paragraphs are compared as a whole.
 */
final class RowValueFinder
{
    public function __construct(
        private readonly PieceSplitter $splitter = new PieceSplitter,
        private readonly PieceValueFinder $finder = new PieceValueFinder,
    ) {}

    /**
     * @param  list<Paragraph>  $paragraphs  one per document
     * @return list<list<array{0: int, 1: int}>> one entry per value, each with [start, end) in every paragraph's text
     */
    public function find(array $paragraphs): array
    {
        $pieces = array_map($this->splitter->split(...), $paragraphs);

        if (count(array_unique(array_map('count', $pieces))) !== 1) {
            return $this->trimmed($paragraphs, $this->finder->find(array_map(fn (Paragraph $p) => $p->text, $paragraphs)));
        }

        $values = [];
        foreach (array_keys($pieces[0]) as $k) {
            $column = array_column($pieces, $k);
            $texts = array_map(fn (TextPiece $piece) => $piece->text, $column);
            if (count(array_unique(array_map(ComparisonText::of(...), $texts))) === 1) {
                continue;
            }
            foreach ($this->finder->find($texts) as $value) {
                $values[] = array_map(fn (array $span, TextPiece $piece) => [$span[0] + $piece->start, $span[1] + $piece->start], $value, $column);
            }
        }

        return $this->trimmed($paragraphs, $values);
    }

    /**
     * Spans without surrounding whitespace.
     *
     * @param  list<Paragraph>  $paragraphs
     * @param  list<list<array{0: int, 1: int}>>  $values
     * @return list<list<array{0: int, 1: int}>>
     */
    private function trimmed(array $paragraphs, array $values): array
    {
        return array_map(fn (array $value) => array_map(function (array $span, Paragraph $paragraph) {
            [$start, $end] = $span;
            $text = mb_substr($paragraph->text, $start, $end - $start);
            $start += mb_strlen($text) - mb_strlen(ltrim($text));

            return [$start, $start + mb_strlen(trim($text))];
        }, $value, $paragraphs), $values);
    }
}
