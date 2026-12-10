<?php

namespace App\Services\Wording;

/**
 * Checks that a wording was chosen for every clause that differs ("Use suggestions" counts: it is a
 * choice the person makes, the preselection alone is not).
 */
final class WordingCheck
{
    /**
     * @param  list<WordingDifference>  $differences
     * @param  array<int, int>  $choices  chosen variant index, by row index
     * @return list<string>
     */
    public function problems(array $differences, array $choices): array
    {
        $problems = [];
        foreach ($differences as $difference) {
            $where = $difference->heading ? "A clause in {$difference->heading}" : 'A clause';
            $choice = $choices[$difference->row] ?? null;
            if ($choice === null) {
                $problems[] = "{$where} is worded differently in your contracts: choose the wording.";
            } elseif (! isset($difference->variants[$choice])) {
                $problems[] = "{$where}: the wording chosen does not exist.";
            }
        }

        return $problems;
    }
}
