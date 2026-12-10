<?php

namespace App\Services\Formats;

/**
 * How a value entered for the new contract compares with the contracts it was made from. The most
 * recent contract is the reference: a value that differs from it needs confirming even when older
 * contracts agree with it.
 */
final readonly class Change
{
    public const SAME_AS_ALL = 'same_as_all';

    public const SAME_AS_SOME = 'same_as_some';

    public const NEW = 'new';

    /**
     * @param  list<string>  $previous  the value as written in each earlier contract
     * @param  list<int>  $sameAs  documents that had this exact value
     */
    public function __construct(
        public string $field,
        public ?string $code,
        public ?string $label,
        public array $previous,
        /** The new value, written as in the field's first place. */
        public string $new,
        /** same_as_all (unchanged, e.g. Northgate's address), same_as_some (e.g. a project used before) or new. */
        public string $status,
        public array $sameAs,
        /** The most recent earlier contract (the reference), or null when that cannot be told. */
        public ?int $latest = null,
        /** The value as written in the most recent contract. */
        public ?string $latestValue = null,
        /** Whether the new value is the one in the most recent contract; null when there is no reference. */
        public ?bool $matchesLatest = null,
    ) {}
}
