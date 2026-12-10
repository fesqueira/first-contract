<?php

namespace App\Services\Docx\Fields;

/**
 * Pairs the words two texts have in common, in order (longest common subsequence).
 */
final class TokenMatcher
{
    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return array<int, int> index in A => index in B, for every common word, in increasing order
     */
    public function pairs(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $pairs = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $pairs[$i++] = $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $pairs;
    }
}
