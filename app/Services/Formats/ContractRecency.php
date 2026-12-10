<?php

namespace App\Services\Formats;

/**
 * Decides which uploaded contract is the most recent, from the contracts' own dates: the effective
 * date when the contracts have one, otherwise the latest date written in each contract. File dates
 * are not used: copied files keep the dates of the file they were copied from.
 *
 * The most recent contract is the reference for values that differ between contracts (retainage
 * 10%, 5%, 10%: the May contract's 5% is the reference, not the majority).
 */
final class ContractRecency
{
    public function rank(FormattedSet $set): ?RecencyRank
    {
        $effective = $set->forCode('contract_effective_date');
        if ($effective && $effective->kind === ValueKind::Date) {
            return $this->ranked(array_map(fn (TypedValue $v) => $v->value, $effective->values), RecencyRank::EFFECTIVE_DATE);
        }

        $latest = array_fill(0, count($set->documents), null);
        foreach ($set->fields as $field) {
            if ($field->kind !== ValueKind::Date) {
                continue;
            }
            foreach ($field->values as $d => $value) {
                $latest[$d] = max($latest[$d] ?? '', $value->value);
            }
        }

        return in_array(null, $latest, true) ? null : $this->ranked($latest, RecencyRank::LATEST_DATE);
    }

    /** @param  list<string>  $dates */
    private function ranked(array $dates, string $source): RecencyRank
    {
        $order = array_keys($dates);
        // Most recent first; equal dates keep upload order.
        usort($order, fn (int $a, int $b) => [$dates[$b], $a] <=> [$dates[$a], $b]);

        return new RecencyRank($order, $dates, $source, count($order) > 1 && $dates[$order[0]] === $dates[$order[1]]);
    }
}
