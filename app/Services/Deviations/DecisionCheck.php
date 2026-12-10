<?php

namespace App\Services\Deviations;

use App\Services\Formats\TypedValue;

/**
 * Blocks a contract until every deviation has an explicit decision, and checks that the value
 * going into the contract is the one decided. The suggestion alone never counts as a decision.
 */
final class DecisionCheck
{
    /**
     * @param  list<Deviation>  $deviations
     * @param  array<string, TypedValue>  $decisions  what the person chose, by field id
     * @param  array<string, TypedValue>  $values  what goes into the contract, by field id
     * @return list<string> problems; empty when every deviation is decided and respected
     */
    public function problems(array $deviations, array $decisions, array $values): array
    {
        $problems = [];
        foreach ($deviations as $deviation) {
            $label = $deviation->label ?? $deviation->field;
            $decision = $decisions[$deviation->field] ?? null;
            if ($decision === null) {
                $problems[] = "{$label} needs a decision.";
            } elseif (! isset($values[$deviation->field]) || ! $values[$deviation->field]->equals($decision)) {
                $problems[] = "{$label}: the value in the contract is not the one decided.";
            }
        }

        return $problems;
    }
}
