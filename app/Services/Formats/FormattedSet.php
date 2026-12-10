<?php

namespace App\Services\Formats;

/**
 * Every field of the contracts with typed values and formats (T15).
 */
final readonly class FormattedSet
{
    /**
     * @param  list<string>  $documents
     * @param  list<FormattedField>  $fields
     */
    public function __construct(public array $documents, public array $fields) {}

    public function field(string $id): ?FormattedField
    {
        foreach ($this->fields as $field) {
            if ($field->id() === $id) {
                return $field;
            }
        }

        return null;
    }

    public function forCode(string $code): ?FormattedField
    {
        foreach ($this->fields as $field) {
            if ($field->mapped->code === $code && $field->variantOf === null) {
                return $field;
            }
        }

        return null;
    }

    /** @return list<FormattedField> the fields a person fills in: every field that is not a variant */
    public function primaries(): array
    {
        return array_values(array_filter($this->fields, fn (FormattedField $f) => $f->variantOf === null));
    }

    /** @return list<FormattedField> */
    public function variantsOf(string $id): array
    {
        return array_values(array_filter($this->fields, fn (FormattedField $f) => $f->variantOf === $id));
    }
}
