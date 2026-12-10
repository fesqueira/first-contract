<?php

namespace App\Services\Deviations;

use App\Services\Formats\ContractRecency;
use App\Services\Formats\FormattedField;
use App\Services\Formats\FormattedSet;
use App\Services\Mapping\Catalog;
use App\Services\Mapping\CatalogField;

/**
 * T16: finds the values that need a decision before a new contract goes out.
 *
 *  - A business term (catalog role "term", such as retainage) whose value differs between the
 *    uploaded contracts. The suggestion is the most recent contract's value, never the majority.
 *  - A value that differs between contracts but has no catalog code: nobody knows what it is yet,
 *    so it cannot be carried over either.
 *
 * Values that are new for every contract (subcontractor, amount, dates) are filled in anyway, and
 * values that are the same in every contract are the company's standard: neither is a deviation.
 * Variants (the amount in words) follow their field and are never asked about on their own.
 */
final class DeviationDetector
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly ContractRecency $recency = new ContractRecency,
    ) {}

    /** @return list<Deviation> */
    public function detect(FormattedSet $set): array
    {
        $rank = $this->recency->rank($set);
        $latest = $rank?->latest();

        $deviations = [];
        foreach ($set->primaries() as $field) {
            if (! $this->differs($field)) {
                continue;
            }
            $role = $field->mapped->code === null ? null : $this->catalog->get($field->mapped->code)?->role;
            if ($field->mapped->code !== null && $role !== CatalogField::TERM) {
                continue;
            }

            $label = $field->mapped->label ?? 'This value';
            $written = $field->mapped->field->values;
            $reason = $field->mapped->code === null
                ? "{$label} differs between your contracts and is not a known field: choose the value for this contract."
                : "{$label} is not the same in all your contracts: choose the value for this contract.";
            if ($latest !== null) {
                $reason .= " The most recent contract ({$set->documents[$latest]}) uses {$written[$latest]}.";
            }

            $deviations[] = new Deviation(
                $field->id(),
                $field->mapped->code,
                $field->mapped->label,
                $written,
                $rank?->dates ?? array_fill(0, count($set->documents), null),
                $latest,
                $latest === null ? null : $field->values[$latest],
                $reason,
            );
        }

        return $deviations;
    }

    private function differs(FormattedField $field): bool
    {
        foreach ($field->values as $value) {
            if (! $value->equals($field->values[0])) {
                return true;
            }
        }

        return false;
    }
}
