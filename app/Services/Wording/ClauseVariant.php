<?php

namespace App\Services\Wording;

/** One wording of a clause, exactly as written, and the contracts that use it. */
final readonly class ClauseVariant
{
    /**
     * @param  list<int>  $documents  document indexes, most recent first
     */
    public function __construct(
        /** The clause word for word, from the most recent contract that uses it; null for "not in these contracts". */
        public ?string $text,
        public array $documents,
    ) {}
}
