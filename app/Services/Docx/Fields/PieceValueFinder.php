<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Alignment\ValuePattern;

/**
 * Finds the values in one aligned piece of text (one per document).
 *
 *  1. A label every document shares at the start ("Name:", "Subcontract No.") is left out.
 *  2. If what remains is the value as a whole, it is one value: the words every document
 *     shares there are part of it ("percent" in "ten percent (10%)", "Inc." in a company name).
 *     That holds when those shared words include at most one ordinary lowercase word.
 *  3. Otherwise (prose with values inside) each differing region is a value of its own.
 */
final class PieceValueFinder
{
    private const MAX_ORDINARY_WORDS = 1;

    public function __construct(
        private readonly LabelTrimmer $labels = new LabelTrimmer,
        private readonly ValueRegionFinder $regions = new ValueRegionFinder,
    ) {}

    /**
     * @param  list<string>  $texts  one per document
     * @return list<list<array{0: int, 1: int}>> one entry per value, each with [start, end) in every text
     */
    public function find(array $texts): array
    {
        $starts = $this->labels->valueStarts($texts);
        $rests = array_map(fn (string $text, int $start) => mb_substr($text, $start), $texts, $starts);

        $regions = $this->regions->find($rests);
        if ($regions === []) {
            return [];
        }

        if ($this->isWholeValue($rests[0], $regions)) {
            $regions = [array_map(fn (string $rest) => [0, mb_strlen($rest)], $rests)];
        }

        return array_map(
            fn (array $region) => array_map(fn (array $span, int $start) => [$span[0] + $start, $span[1] + $start], $region, $starts),
            $regions,
        );
    }

    /**
     * @param  list<list<array{0: int, 1: int}>>  $regions
     */
    private function isWholeValue(string $reference, array $regions): bool
    {
        $ordinary = 0;
        foreach (WordTokenizer::tokens($reference) as $token) {
            foreach ($regions as $region) {
                if ($token['start'] >= $region[0][0] && $token['end'] <= $region[0][1]) {
                    continue 2;
                }
            }
            $ordinary += ValuePattern::isOrdinaryWord($token['text']) ? 1 : 0;
        }

        return $ordinary <= self::MAX_ORDINARY_WORDS;
    }
}
