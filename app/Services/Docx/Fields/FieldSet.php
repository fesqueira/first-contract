<?php

namespace App\Services\Docx\Fields;

final readonly class FieldSet
{
    /**
     * @param  list<string>  $documents  document names, in the order given
     * @param  list<Field>  $fields  in the order of their first occurrence
     */
    public function __construct(
        public array $documents,
        public array $fields,
    ) {}

    /** The field whose value in the given document is $value (case and spacing ignored). */
    public function find(string $value, int $document = 0): ?Field
    {
        $key = FieldGrouper::key($value);
        foreach ($this->fields as $field) {
            if (FieldGrouper::key($field->values[$document]) === $key) {
                return $field;
            }
        }

        return null;
    }
}
