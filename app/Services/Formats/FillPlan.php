<?php

namespace App\Services\Formats;

final readonly class FillPlan
{
    /**
     * @param  list<Fill>  $fills
     * @param  list<string>  $problems  values that are missing, cannot be written in a place's format, or did not read back
     */
    public function __construct(public array $fills, public array $problems) {}

    public function ok(): bool
    {
        return $this->problems === [];
    }
}
