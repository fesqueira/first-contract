<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Data\StoryType;

/**
 * One place in the aligned contracts where a value appears, with its location in every document.
 */
final readonly class FieldOccurrence
{
    /**
     * @param  list<ValueLocation>  $locations  one per document
     */
    public function __construct(
        /** Index of the row in Alignment->rows. */
        public int $row,
        public StoryType $story,
        public ?string $heading,
        public array $locations,
        /** True when this occurrence is the field's value written in capitals ("GULFSTREAM MECHANICAL SERVICES, INC."). */
        public bool $uppercase = false,
    ) {}

    /** @return list<string> */
    public function values(): array
    {
        return array_map(fn (ValueLocation $location) => $location->text, $this->locations);
    }

    public function asUppercase(): self
    {
        return new self($this->row, $this->story, $this->heading, $this->locations, true);
    }
}
