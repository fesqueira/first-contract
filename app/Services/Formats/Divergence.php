<?php

namespace App\Services\Formats;

/** Two spellings of one value that disagree inside an uploaded contract. */
final readonly class Divergence
{
    /**
     * @param  list<string>  $fields  field ids involved
     */
    public function __construct(
        /** Index of the document, as in FormattedSet->documents. */
        public int $document,
        public array $fields,
        public string $message,
        /** "error": the contract contradicts itself; "check": probably the same value, worth a look. */
        public string $severity,
    ) {}
}
