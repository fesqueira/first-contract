<?php

namespace App\Services\Ready;

use App\Services\Formats\TypedValue;
use App\Services\Job\DateOrder;
use App\Services\Job\DateOrderMessages;
use App\Services\Templates\StoredTemplate;

/** Item 3: the dates make sense. DateOrder compares them, DateOrderMessages words the result; this only makes the check of it. */
final class DateOrderCheck
{
    public function __construct(
        private readonly DateOrder $order = new DateOrder,
        private readonly DateOrderMessages $messages = new DateOrderMessages,
    ) {}

    /**
     * @param  array<string, TypedValue>  $values  by field id
     * @param  array<string, string|null>  $inputs  what Renee typed, by field id
     */
    public function check(StoredTemplate $template, array $values, array $inputs): CheckResult
    {
        $result = $this->order->compare($template, $values, $inputs);

        return new CheckResult(
            'dates',
            'The dates make sense',
            $result->ok() ? $this->messages->passed($result) : [],
            $this->messages->problems($result),
        );
    }
}
