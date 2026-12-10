<?php

namespace App\Services\Mapping;

/** A labelled value in a paragraph that is the same in every file ("Name: Daniel R. Whitaker"). */
final readonly class ConstantCandidate
{
    public function __construct(public int $row, public ValueContext $context) {}
}
