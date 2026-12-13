<?php

namespace App\Services\Mapping;

use App\Services\Docx\Fields\Field;
use App\Services\Docx\Fields\FieldGrouper;
use App\Services\Formats\FormattedField;
use App\Services\Formats\FormattedSet;

/**
 * The fields a template already has, and which of its contracts are still there when its files are
 * analysed again (one contract added or removed). A field is recognised by its values in those contracts.
 */
final readonly class KnownFields
{
    /** @param  array<int, int>  $documents  index in the template => index in the new analysis */
    public function __construct(public FormattedSet $set, public MappingSource $source, public array $documents) {}

    /** The known field a detected one is: the same value, in the same contracts. */
    public function match(Field $detected, FieldKind $kind): ?FormattedField
    {
        foreach ($this->set->fields as $field) {
            if ($field->mapped->kind === $kind && $this->sameValues($field->mapped->field->values, $detected->values)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * @param  list<string|null>  $known  a value per contract of the template
     * @param  list<string|null>  $new  a value per contract of the new analysis
     */
    public function sameValues(array $known, array $new): bool
    {
        foreach ($this->documents as $before => $now) {
            if (FieldGrouper::key((string) $known[$before]) !== FieldGrouper::key((string) $new[$now])) {
                return false;
            }
        }

        return true;
    }
}
