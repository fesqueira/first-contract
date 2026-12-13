<?php

namespace App\Services\Job;

use App\Services\Formats\TypedValue;
use App\Services\Templates\StoredTemplate;

/**
 * Compares the dates of a contract with each other: it takes effect no later than the day the work
 * starts, and the work starts before it is completed. This is the only place that knows these rules.
 * A date that could not be compared is reported, never skipped in silence; DateOrderMessages says it
 * in words.
 */
final class DateOrder
{
    /**
     * @param  array<string, TypedValue>  $values  the values that could be read, by field id
     * @param  array<string, string|null>  $inputs  what was typed, by field id
     */
    public function compare(StoredTemplate $template, array $values, array $inputs): DateOrderResult
    {
        $dates = $missing = $unreadable = $notInTemplate = [];
        foreach (ContractDate::cases() as $date) {
            $id = $template->fields->forCode($date->value)?->id();
            $typed = trim((string) ($inputs[$id ?? ''] ?? ''));
            match (true) {
                $id === null => $notInTemplate[] = $date,
                isset($values[$id]) => $dates[$date->value] = $values[$id]->dateTime(),
                $typed === '' => $missing[] = $date,
                default => $unreadable[$date->value] = $typed,
            };
        }

        return new DateOrderResult($dates, $missing, $unreadable, $notInTemplate, $this->conflicts(
            $dates[ContractDate::Effective->value] ?? null,
            $dates[ContractDate::Start->value] ?? null,
            $dates[ContractDate::Completion->value] ?? null,
        ));
    }

    /** @return list<DateConflict> at most one per date to correct */
    private function conflicts(?\DateTimeImmutable $effective, ?\DateTimeImmutable $start, ?\DateTimeImmutable $completion): array
    {
        $conflicts = [];
        if ($start && $completion && $start >= $completion) {
            $conflicts[] = DateConflict::CompletedBeforeStart;
        }
        if ($effective && $completion && $effective > $completion) {
            $conflicts[] = DateConflict::EffectiveAfterCompletion;
        } elseif ($effective && $start && $effective > $start) {
            $conflicts[] = DateConflict::EffectiveAfterStart;
        }

        return $conflicts;
    }
}
