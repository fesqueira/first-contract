<?php

namespace App\Services\Mapping;

/** A row whose wording differs between files: maybe per-contract prose such as the scope description. */
final readonly class ProseCandidate
{
    /** @param  list<string>  $texts  one per document */
    public function __construct(public int $row, public ?string $heading, public array $texts, public ValueContext $context) {}
}
