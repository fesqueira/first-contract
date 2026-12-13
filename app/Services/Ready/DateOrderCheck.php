<?php

namespace App\Services\Ready;

use App\Services\Formats\TypedValue;
use App\Services\Job\DateOrder;
use App\Services\Templates\StoredTemplate;

/** Item 3: the dates make sense (DateOrder): the contract takes effect, the work starts, the work is completed. */
final class DateOrderCheck
{
    public function __construct(private readonly DateOrder $order = new DateOrder) {}

    /** @param  array<string, TypedValue>  $values  by field id */
    public function check(StoredTemplate $template, array $values): CheckResult
    {
        $title = 'The dates make sense';
        $problems = array_values($this->order->problems($template, $values));
        if ($problems !== []) {
            return new CheckResult('dates', $title, [], $problems);
        }

        $effective = $this->order->date($template, $values, DateOrder::EFFECTIVE);
        $from = $this->order->date($template, $values, DateOrder::START);
        $to = $this->order->date($template, $values, DateOrder::COMPLETION);
        $passed = [];
        if ($effective && $from) {
            $passed[] = "The contract takes effect on {$effective->format('F j, Y')}, no later than the start of the work.";
        }
        $passed[] = $from && $to
            ? "The work starts on {$from->format('F j, Y')}, {$from->diff($to)->days} days before completion on {$to->format('F j, Y')}."
            : 'This contract has no start and completion dates to compare.';

        return new CheckResult('dates', $title, $passed);
    }
}
