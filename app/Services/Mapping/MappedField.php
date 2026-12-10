<?php

namespace App\Services\Mapping;

use App\Services\Docx\Fields\Field;

/**
 * A field with the catalog code it fills, once checked.
 */
final readonly class MappedField
{
    /**
     * @param  list<string>  $issues  why a suggestion was not used, or what a person should look at
     */
    public function __construct(
        public Field $field,
        public FieldKind $kind,
        /** Null when no code fits: a person maps it, or the catalog is extended (T14). */
        public ?string $code,
        public ?string $label,
        public ?string $type,
        public ?MappingSource $source,
        public string $reason,
        public array $issues = [],
    ) {}
}
