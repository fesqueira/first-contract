<?php

namespace App\Services\Formats;

use App\Services\Docx\Fields\FieldGrouper;

/**
 * Compares the values entered for the new contract with the earlier contracts, field by field,
 * so the person confirms every change before the contract goes out. The most recent contract is
 * the reference (ContractRecency), never the majority.
 */
final class ChangeReport
{
    public function __construct(private readonly ContractRecency $recency = new ContractRecency) {}

    /**
     * @param  array<string, TypedValue>  $values  by field id, as given to FillPlanner
     * @return list<Change> one per field a person fills, in field order; fields with no value are left out
     */
    public function compare(FormattedSet $set, array $values): array
    {
        $latest = $this->recency->rank($set)?->latest();

        $changes = [];
        foreach ($set->primaries() as $field) {
            $value = $values[$field->id()] ?? null;
            if ($value === null) {
                continue;
            }
            $sameAs = array_keys(array_filter($field->values, fn (TypedValue $previous) => $this->same($previous, $value)));
            $status = match (true) {
                count($sameAs) === count($field->values) => Change::SAME_AS_ALL,
                $sameAs !== [] => Change::SAME_AS_SOME,
                default => Change::NEW,
            };
            $changes[] = new Change(
                $field->id(),
                $field->mapped->code,
                $field->mapped->label,
                $field->mapped->field->values,
                $field->displayFormat()->render($value) ?? $value->value,
                $status,
                $sameAs,
                $latest,
                $latest === null ? null : $field->mapped->field->values[$latest],
                $latest === null ? null : in_array($latest, $sameAs, true),
            );
        }

        return $changes;
    }

    private function same(TypedValue $a, TypedValue $b): bool
    {
        return $a->kind === ValueKind::Text
            ? FieldGrouper::key($a->value) === FieldGrouper::key($b->value)
            : $a->equals($b);
    }
}
