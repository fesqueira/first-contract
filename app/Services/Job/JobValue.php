<?php

namespace App\Services\Job;

/** A value found for one field of the form, and where it came from. */
final readonly class JobValue
{
    public const NOTES = 'notes';

    /** Read from the notes but not written there word for word (a title made from the scope): Renee checks it. */
    public const SUGGESTED = 'suggested';

    public const EARLIER_CONTRACT = 'earlier_contract';

    public const TODAY = 'today';

    /** The next number after the earlier ones of the same project (quote = the number it follows): Renee checks it. */
    public const NEXT_NUMBER = 'next_number';

    public function __construct(
        public string $field,
        public string $text,
        public string $source,
        /** The words of the notes it comes from. */
        public ?string $quote = null,
        /** Index of the template's contract it was taken from. */
        public ?int $document = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'text' => $this->text,
            'source' => $this->source,
            'quote' => $this->quote,
            'document' => $this->document,
        ], fn ($v) => $v !== null);
    }
}
