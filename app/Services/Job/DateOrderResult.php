<?php

namespace App\Services\Job;

/** What DateOrder found: facts only, no text. Every date is in exactly one of the first four lists. */
final readonly class DateOrderResult
{
    /**
     * @param  array<string, \DateTimeImmutable>  $dates  the dates compared, by catalog code
     * @param  list<ContractDate>  $missing  the template has this date, and it was left empty
     * @param  array<string, string>  $unreadable  what was typed for a date and cannot be read as one, by catalog code
     * @param  list<ContractDate>  $notInTemplate  contracts of this kind do not have this date
     * @param  list<DateConflict>  $conflicts
     */
    public function __construct(
        public array $dates,
        public array $missing,
        public array $unreadable,
        public array $notInTemplate,
        public array $conflicts,
    ) {}

    /** Every date the template has was compared, and none contradicts another. */
    public function ok(): bool
    {
        return $this->missing === [] && $this->unreadable === [] && $this->conflicts === [];
    }

    public function date(ContractDate $date): ?\DateTimeImmutable
    {
        return $this->dates[$date->value] ?? null;
    }
}
