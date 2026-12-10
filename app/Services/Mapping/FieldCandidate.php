<?php

namespace App\Services\Mapping;

use App\Services\Docx\Fields\Field;

/** A detected field and the words around each of its occurrences. */
final readonly class FieldCandidate
{
    /** @param  list<ValueContext>  $contexts  one per occurrence */
    public function __construct(public Field $field, public array $contexts) {}
}
