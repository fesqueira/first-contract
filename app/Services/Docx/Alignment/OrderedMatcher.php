<?php

namespace App\Services\Docx\Alignment;

/**
 * Finds the pairs between two sequences that keep both in order and add up to
 * the highest score (a longest-path alignment, like a diff with weights).
 *
 * It knows nothing about paragraphs: it only reads a table of scores.
 *
 * @internal used by SequenceAligner
 */
final class OrderedMatcher
{
    private const EPSILON = 1e-9;

    /**
     * @param  array<int, array<int, ?float>>  $scores  $scores[row][item]; null means the two may not be paired
     * @return list<array{0: ?int, 1: ?int}> steps in order: [row, item] paired, [row, null] or [null, item] left unpaired
     */
    public function match(array $scores, int $rowCount, int $itemCount): array
    {
        // best[i][j]: highest total score for rows i.. and items j..
        $best = array_fill(0, $rowCount + 1, array_fill(0, $itemCount + 1, 0.0));
        for ($i = $rowCount - 1; $i >= 0; $i--) {
            for ($j = $itemCount - 1; $j >= 0; $j--) {
                $skip = max($best[$i + 1][$j], $best[$i][$j + 1]);
                $score = $scores[$i][$j] ?? null;
                $best[$i][$j] = $score === null ? $skip : max($skip, $score + $best[$i + 1][$j + 1]);
            }
        }

        // Walk forward; on ties prefer a pair, then leaving the row unpaired.
        $steps = [];
        $i = $j = 0;
        while ($i < $rowCount || $j < $itemCount) {
            $score = $i < $rowCount && $j < $itemCount ? ($scores[$i][$j] ?? null) : null;
            if ($score !== null && abs($best[$i][$j] - ($score + $best[$i + 1][$j + 1])) < self::EPSILON) {
                $steps[] = [$i++, $j++];
            } elseif ($j >= $itemCount || ($i < $rowCount && abs($best[$i][$j] - $best[$i + 1][$j]) < self::EPSILON)) {
                $steps[] = [$i++, null];
            } else {
                $steps[] = [null, $j++];
            }
        }

        return $steps;
    }
}
