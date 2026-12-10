<?php

namespace App\Services\Deviations;

use App\Services\Formats\TypedValue;

/**
 * A business value the uploaded contracts disagree on (retainage 10%, 5%, 10%). It needs a
 * decision: it is never copied from an earlier contract without the person choosing it.
 */
final readonly class Deviation
{
    /**
     * @param  list<string>  $values  the value as written in each contract, by document index
     * @param  list<?string>  $dates  each contract's date (Y-m-d) when known, by document index
     */
    public function __construct(
        public string $field,
        public ?string $code,
        public ?string $label,
        public array $values,
        public array $dates,
        /** The most recent contract, whose value is suggested; null when that cannot be told. */
        public ?int $suggestedFrom,
        public ?TypedValue $suggestion,
        /** Why it needs a decision, in plain words. */
        public string $reason,
    ) {}
}
