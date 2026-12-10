<?php

namespace App\Services\Formats;

use App\Services\Docx\Fields\FieldOccurrence;

/** One place a field is written, with the format it is written in there. */
final readonly class Slot
{
    public function __construct(public FieldOccurrence $occurrence, public ValueFormat $format) {}
}
