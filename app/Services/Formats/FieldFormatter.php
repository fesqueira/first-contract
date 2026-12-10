<?php

namespace App\Services\Formats;

use App\Services\Mapping\FieldKind;
use App\Services\Mapping\FieldMapping;
use App\Services\Mapping\MappedField;

/**
 * Turns mapped fields into typed values with a format for every place they are written.
 * A field is a date, an amount or a percentage only when every place of it parses in a known
 * format in every file, with the same meaning; otherwise it is text (as written, or in capitals).
 */
final class FieldFormatter
{
    public function __construct(
        private readonly FormatDetector $detector = new FormatDetector,
        private readonly VariantLinker $linker = new VariantLinker,
    ) {}

    public function format(FieldMapping $mapping): FormattedSet
    {
        return new FormattedSet($mapping->documents, $this->linker->link(array_map($this->field(...), $mapping->fields)));
    }

    private function field(MappedField $mapped): FormattedField
    {
        $field = $mapped->field;
        if ($mapped->kind !== FieldKind::Prose) {
            $detected = [];
            foreach ($field->occurrences as $occurrence) {
                $detected[] = $this->detector->detect(array_map(fn ($l) => $l->text, $occurrence->locations));
            }
            if (! in_array(null, $detected, true) && $this->agree($detected)) {
                return new FormattedField($mapped, $detected[0]['format']->kind(), $detected[0]['values'], array_map(
                    fn ($occurrence, array $d) => new Slot($occurrence, $d['format']),
                    $field->occurrences,
                    $detected,
                ));
            }
        }

        return new FormattedField(
            $mapped,
            ValueKind::Text,
            array_map(fn (string $value) => TypedValue::text($value), $field->values),
            array_map(fn ($occurrence) => new Slot($occurrence, new TextFormat($occurrence->uppercase)), $field->occurrences),
        );
    }

    /** @param  list<array{format: ValueFormat, values: list<TypedValue>}>  $detected */
    private function agree(array $detected): bool
    {
        foreach ($detected as $d) {
            foreach ($d['values'] as $i => $value) {
                if (! $value->equals($detected[0]['values'][$i])) {
                    return false;
                }
            }
        }

        return true;
    }
}
