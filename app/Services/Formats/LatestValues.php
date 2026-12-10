<?php

namespace App\Services\Formats;

/**
 * The value of each field in the most recent contract: the suggestion shown for values that differ
 * between contracts (retainage), which the person still confirms.
 */
final class LatestValues
{
    public function __construct(private readonly ContractRecency $recency = new ContractRecency) {}

    /** @return array<string, TypedValue> by field id, for every field a person fills; empty when the most recent contract cannot be told */
    public function of(FormattedSet $set): array
    {
        $latest = $this->recency->rank($set)?->latest();
        if ($latest === null) {
            return [];
        }

        $values = [];
        foreach ($set->primaries() as $field) {
            $values[$field->id()] = $field->values[$latest];
        }

        return $values;
    }
}
