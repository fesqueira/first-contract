<?php

namespace App\Services\Mapping;

/** A value that is the same in every file, with the catalog code it fills. */
final readonly class ConstantSuggestion
{
    public function __construct(public string $code, public string $value, public int $row, public string $reason) {}
}
