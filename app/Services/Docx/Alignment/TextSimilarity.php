<?php

namespace App\Services\Docx\Alignment;

/**
 * How similar two texts are, from 0 (no words in common) to 1 (same words in the same order).
 *
 * Words are letters and digits; case and punctuation are ignored. The score is
 * 2 × (words in common, in order) / (words in A + words in B).
 */
final class TextSimilarity
{
    public static function ratio(string $a, string $b): float
    {
        $wordsA = self::words($a);
        $wordsB = self::words($b);
        $total = count($wordsA) + count($wordsB);

        if ($total === 0) {
            return 1.0;
        }

        return (float) (2 * self::commonInOrder($wordsA, $wordsB) / $total);
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $matches);

        return $matches[0];
    }

    /**
     * Length of the longest common subsequence.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function commonInOrder(array $a, array $b): int
    {
        $previous = array_fill(0, count($b) + 1, 0);
        foreach ($a as $wordA) {
            $current = [0];
            foreach ($b as $j => $wordB) {
                $current[$j + 1] = $wordA === $wordB ? $previous[$j] + 1 : max($previous[$j + 1], $current[$j]);
            }
            $previous = $current;
        }

        return $previous[count($b)];
    }
}
