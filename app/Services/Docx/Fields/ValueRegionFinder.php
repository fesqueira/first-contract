<?php

namespace App\Services\Docx\Fields;

/**
 * Finds the places where the texts of an aligned row differ, word by word, and
 * where each place sits in every text.
 *
 * Every text is compared with the first one. Words of the first text that differ
 * in any document are merged into regions, so one region covers the same value in
 * all documents even when only some of them disagree. A region is bounded by words
 * every document shares, which gives its position in each text.
 *
 * Two regions with a single shared name-like word between them are one value
 * ("Daniel R. Whitaker" and "Angela R. Brooks"). A region that ends in a comma takes
 * the shared word after it when that word looks like part of a value: "March 9, 2026",
 * "Summit Ridge Electric, Inc.".
 */
final class ValueRegionFinder
{
    public function __construct(private readonly TokenMatcher $matcher = new TokenMatcher) {}

    /**
     * @param  list<string>  $texts  one per document
     * @return list<list<array{0: int, 1: int}>> one entry per region, each with [start, end) in every text (empty when the value is missing there)
     */
    public function find(array $texts): array
    {
        $tokens = array_map(WordTokenizer::tokens(...), array_values($texts));
        $words = array_map(fn (array $list) => array_column($list, 'text'), $tokens);
        $n = count($words[0]);

        // Slot 2k is the gap before word k of the first text, slot 2k+1 is word k; a marked slot differs somewhere.
        $marked = array_fill(0, 2 * $n + 1, false);
        $pairs = [$n > 0 ? range(0, $n - 1) : []];
        foreach (array_slice($words, 1, null, true) as $d => $other) {
            $pairs[$d] = $this->matcher->pairs($words[0], $other);
            $this->mark($marked, $pairs[$d], $n, count($other));
        }

        for ($k = 1; $k < $n - 1; $k++) {
            if ($marked[2 * $k - 1] && $marked[2 * $k + 3] && $this->isValueWord($words[0][$k])) {
                $marked[2 * $k + 1] = true;
            }
        }

        do {
            $regions = $this->regions($marked);
            $extended = false;
            foreach ($regions as [$prev, $next]) {
                if ($next < $n && $this->continuesValue($tokens, $pairs, $prev, $next)) {
                    $marked[2 * $next + 1] = true;
                    $extended = true;
                }
            }
        } while ($extended);

        return array_map(
            fn (array $region) => array_map(
                fn (int $d) => $this->span($tokens[$d], $pairs[$d], $region[0], $region[1], $n),
                array_keys($tokens),
            ),
            $regions,
        );
    }

    /**
     * @param  list<bool>  $marked
     * @param  array<int, int>  $pairs
     */
    private function mark(array &$marked, array $pairs, int $n, int $m): void
    {
        for ($k = 0; $k < $n; $k++) {
            if (! isset($pairs[$k])) {
                $marked[2 * $k + 1] = true;
            }
        }

        // Words of the other text with no partner: mark the gap where they sit.
        $previous = [-1, -1];
        foreach ([...$this->pairList($pairs), [$n, $m]] as [$k, $j]) {
            if ($j - $previous[1] > 1) {
                $marked[2 * ($previous[0] + 1)] = true;
            }
            $previous = [$k, $j];
        }
    }

    /**
     * Regions as [index of the shared word before, index of the shared word after] in the first text
     * (-1 and n stand for the start and end of the text).
     *
     * @param  list<bool>  $marked
     * @return list<array{0: int, 1: int}>
     */
    private function regions(array $marked): array
    {
        $regions = [];
        $first = $last = null;
        foreach ($marked as $slot => $isMarked) {
            if ($isMarked) {
                $first ??= $slot;
                $last = $slot;
            } elseif ($slot % 2 === 1 && $first !== null) {
                // A shared word closes the region; an unmarked gap does not.
                $regions[] = $this->bounds($first, $last);
                $first = null;
            }
        }
        if ($first !== null) {
            $regions[] = $this->bounds($first, $last);
        }

        return $regions;
    }

    /** @return array{0: int, 1: int} the shared word before the first marked slot and after the last one */
    private function bounds(int $first, int $last): array
    {
        return [intdiv($first, 2) - 1, intdiv($last + 1, 2)];
    }

    /**
     * @param  list<list<array{text: string, start: int, end: int}>>  $tokens
     * @param  list<array<int, int>>  $pairs
     */
    private function continuesValue(array $tokens, array $pairs, int $prev, int $next): bool
    {
        if (! $this->isValueWord($tokens[0][$next]['text'])) {
            return false;
        }

        foreach ($tokens as $d => $list) {
            $lastInRegion = $pairs[$d][$next] - 1;
            $firstInRegion = $prev < 0 ? 0 : $pairs[$d][$prev] + 1;
            if ($lastInRegion < $firstInRegion || ! str_ends_with($list[$lastInRegion]['text'], ',')) {
                return false;
            }
        }

        return true;
    }

    /** Starts with a capital or a digit: an initial, a name, a year ("and" or "of" do not count). */
    private function isValueWord(string $word): bool
    {
        return preg_match('/^[("“]?[\p{Lu}\p{N}]/u', $word) === 1;
    }

    /**
     * @param  list<array{text: string, start: int, end: int}>  $tokens
     * @param  array<int, int>  $pairs
     * @return array{0: int, 1: int}
     */
    private function span(array $tokens, array $pairs, int $prev, int $next, int $n): array
    {
        $from = $prev < 0 ? 0 : $pairs[$prev] + 1;
        $to = $next >= $n ? count($tokens) - 1 : $pairs[$next] - 1;

        if ($to < $from) {
            $at = $from > 0 ? $tokens[$from - 1]['end'] : 0;

            return [$at, $at];
        }

        return [$tokens[$from]['start'], $tokens[$to]['end']];
    }

    /**
     * @param  array<int, int>  $pairs
     * @return list<array{0: int, 1: int}>
     */
    private function pairList(array $pairs): array
    {
        return array_map(fn (int $k, int $j) => [$k, $j], array_keys($pairs), $pairs);
    }
}
