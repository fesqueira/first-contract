<?php

namespace App\Services\Mapping;

/** A catalog code suggested for a detected field (null: no code fits). */
final readonly class LabelSuggestion
{
    public function __construct(public string $fieldId, public ?string $code, public string $reason) {}
}
