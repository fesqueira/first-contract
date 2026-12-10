<?php

namespace App\Services\Mapping;

/**
 * The result of T13: every field with its catalog code (or none), checked by code.
 */
final readonly class FieldMapping
{
    /**
     * @param  list<string>  $documents
     * @param  list<MappedField>  $fields  values that change, then constants, then prose
     * @param  list<string>  $notes  how the mapping was made and suggestions that were dropped
     */
    public function __construct(
        public array $documents,
        public MappingSource $source,
        public array $fields,
        public array $notes = [],
    ) {}

    public function forCode(string $code): ?MappedField
    {
        foreach ($this->fields as $field) {
            if ($field->code === $code) {
                return $field;
            }
        }

        return null;
    }

    public function forField(string $id): ?MappedField
    {
        foreach ($this->fields as $field) {
            if ($field->field->id === $id) {
                return $field;
            }
        }

        return null;
    }
}
