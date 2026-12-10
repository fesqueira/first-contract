<?php

namespace App\Services\Mapping;

/** Whether a row whose wording differs is per-contract prose for a catalog code (null: a real wording difference). */
final readonly class ProseSuggestion
{
    public function __construct(public int $row, public ?string $code, public string $reason) {}
}
