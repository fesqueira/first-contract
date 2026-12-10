<?php

namespace App\Services\Ready;

/**
 * What screen 5 sends about this job: the values, where each came from, the wording chosen, and the
 * deviations Renee confirmed (the value she confirmed, by field id).
 */
final readonly class JobInput
{
    /**
     * @param  array<string, string|null>  $values  by field id
     * @param  array<string, string>  $sources  typed, notes, suggested, earlier_contract, today, next_number
     * @param  array<int|string, int>  $wording  chosen variant, by row
     * @param  array<string, string>  $confirmations  the value confirmed for each deviation, by field id
     */
    public function __construct(
        public array $values,
        public array $sources = [],
        public array $wording = [],
        public array $confirmations = [],
    ) {}
}
