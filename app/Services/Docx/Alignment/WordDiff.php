<?php

namespace App\Services\Docx\Alignment;

/**
 * The parts where two texts differ, word by word.
 */
final class WordDiff
{
    /**
     * @return list<array{0: list<string>, 1: list<string>}> each differing segment as [words in A, words in B]; one side may be empty
     */
    public static function segments(string $a, string $b): array
    {
        $wordsA = self::words($a);
        $wordsB = self::words($b);
        $n = count($wordsA);
        $m = count($wordsB);

        // Longest common subsequence table, filled from the end so the walk below goes forward.
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $wordsA[$i] === $wordsB[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $segments = [];
        $pendingA = $pendingB = [];
        $i = $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $wordsA[$i] === $wordsB[$j]) {
                if ($pendingA || $pendingB) {
                    $segments[] = [$pendingA, $pendingB];
                    $pendingA = $pendingB = [];
                }
                $i++;
                $j++;
            } elseif ($j >= $m || ($i < $n && $lcs[$i + 1][$j] >= $lcs[$i][$j + 1])) {
                $pendingA[] = $wordsA[$i++];
            } else {
                $pendingB[] = $wordsB[$j++];
            }
        }
        if ($pendingA || $pendingB) {
            $segments[] = [$pendingA, $pendingB];
        }

        return $segments;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    }
}
