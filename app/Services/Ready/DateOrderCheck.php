<?php

namespace App\Services\Ready;

use App\Services\Formats\TypedValue;
use App\Services\Templates\StoredTemplate;

/** Item 3: the dates make sense: the work starts before it is due to be completed. */
final class DateOrderCheck
{
    /** @param  array<string, TypedValue>  $values  by field id */
    public function check(StoredTemplate $template, array $values): CheckResult
    {
        $start = $this->value($template, $values, 'project_estimated_start_date');
        $end = $this->value($template, $values, 'project_estimated_end_date');
        $title = 'The dates make sense';
        if ($start === null || $end === null) {
            return new CheckResult('dates', $title, ['This contract has no start and completion dates to compare.']);
        }
        $from = $start->dateTime();
        $to = $end->dateTime();
        if ($from >= $to) {
            return new CheckResult('dates', $title, [], ["The work starts on {$from->format('F j, Y')}, which is not before completion on {$to->format('F j, Y')}."]);
        }
        $days = $from->diff($to)->days;

        return new CheckResult('dates', $title, ["The work starts on {$from->format('F j, Y')}, {$days} days before completion on {$to->format('F j, Y')}."]);
    }

    private function value(StoredTemplate $template, array $values, string $code): ?TypedValue
    {
        $field = $template->fields->forCode($code);

        return $field ? ($values[$field->id()] ?? null) : null;
    }
}
