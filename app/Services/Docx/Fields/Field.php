<?php

namespace App\Services\Docx\Fields;

/**
 * A value that changes from contract to contract, with every place it appears.
 */
final readonly class Field
{
    /**
     * @param  list<string>  $values  the value in each document, as written in its first occurrence that is not in capitals
     * @param  list<FieldOccurrence>  $occurrences  in row order
     */
    public function __construct(
        public string $id,
        public array $values,
        public array $occurrences,
    ) {}
}
