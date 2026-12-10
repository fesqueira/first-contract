<?php

namespace App\Services\Formats;

use App\Services\Docx\Fields\FieldOccurrence;

/** The text to write at one place of the new contract. */
final readonly class Fill
{
    public function __construct(
        /** The field the place belongs to (a variant keeps its own id). */
        public string $field,
        public FieldOccurrence $occurrence,
        public string $text,
        public string $format,
    ) {}
}
