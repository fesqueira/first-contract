<?php

namespace App\Services\Templates;

/** An uploaded file that does not look like the others (a purchase order among subcontracts). */
final readonly class OddFile
{
    public function __construct(
        public int $document,
        public string $name,
        /** Highest share of wording it has with any other file, 0 to 1. */
        public float $similarity,
    ) {}
}
