<?php

namespace App\Services\Job;

use App\Services\Formats\TypedValue;
use App\Services\Templates\StoredTemplate;

/**
 * Compares the dates of a contract with each other: it takes effect no later than the day the work
 * starts, and the work starts before it is completed. A contract that takes effect after the work is
 * completed cannot be right, so Renee cannot go on until the dates agree. Each problem is reported on
 * the field to correct; a date that is missing is not compared.
 */
final class DateOrder
{
    public const EFFECTIVE = 'contract_effective_date';

    public const START = 'project_estimated_start_date';

    public const COMPLETION = 'project_estimated_end_date';

    /**
     * @param  array<string, TypedValue>  $values  by field id
     * @return array<string, string> what is wrong, by the id of the field to correct
     */
    public function problems(StoredTemplate $template, array $values): array
    {
        $effective = $this->date($template, $values, self::EFFECTIVE);
        $start = $this->date($template, $values, self::START);
        $completion = $this->date($template, $values, self::COMPLETION);

        $problems = [];
        if ($start && $completion && $start >= $completion) {
            $problems[$this->id($template, self::COMPLETION)] = "The work starts on {$this->write($start)}, which is not before completion on {$this->write($completion)}.";
        }
        if ($effective && $completion && $effective > $completion) {
            $problems[$this->id($template, self::EFFECTIVE)] = "The contract takes effect on {$this->write($effective)}, after the work is completed on {$this->write($completion)}. Write a date no later than the start of the work.";
        } elseif ($effective && $start && $effective > $start) {
            $problems[$this->id($template, self::EFFECTIVE)] = "The contract takes effect on {$this->write($effective)}, after the work starts on {$this->write($start)}. Write a date no later than the start of the work.";
        }

        return $problems;
    }

    /** @param  array<string, TypedValue>  $values  by field id */
    public function date(StoredTemplate $template, array $values, string $code): ?\DateTimeImmutable
    {
        return ($values[$this->id($template, $code) ?? ''] ?? null)?->dateTime();
    }

    private function id(StoredTemplate $template, string $code): ?string
    {
        return $template->fields->forCode($code)?->id();
    }

    private function write(\DateTimeImmutable $date): string
    {
        return $date->format('F j, Y');
    }
}
