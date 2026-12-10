<?php

namespace App\Services\Formats;

/** The uploaded contracts from the most recent to the oldest, and how that was decided. */
final readonly class RecencyRank
{
    public const EFFECTIVE_DATE = 'effective_date';

    public const LATEST_DATE = 'latest_date_in_contract';

    /**
     * @param  list<int>  $order  document indexes, most recent first
     * @param  list<string>  $dates  the date (Y-m-d) used for each document, by document index
     */
    public function __construct(
        public array $order,
        public array $dates,
        public string $source,
        /** True when the two most recent contracts carry the same date: the person should say which one is the standard. */
        public bool $tied,
    ) {}

    public function latest(): int
    {
        return $this->order[0];
    }
}
