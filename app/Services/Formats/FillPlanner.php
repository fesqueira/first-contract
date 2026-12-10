<?php

namespace App\Services\Formats;

use App\Services\Docx\Fields\FieldGrouper;

/**
 * Writes each value a person entered in the format of every place it goes, variants included,
 * then reads every written text back and checks it means the value entered. Nothing is written
 * when a check fails: the problem is reported instead.
 */
final class FillPlanner
{
    /**
     * @param  array<string, TypedValue>  $values  one value per field a person fills (FormattedSet::primaries()), by field id
     */
    public function plan(FormattedSet $set, array $values): FillPlan
    {
        $fills = [];
        $problems = [];
        foreach ($set->primaries() as $field) {
            $label = $field->mapped->label ?? $field->id();
            $value = $values[$field->id()] ?? null;
            if ($value === null) {
                $problems[] = "{$label}: no value.";

                continue;
            }
            if ($value->kind !== $field->kind) {
                $problems[] = "{$label}: expected a {$field->kind->value}, got a {$value->kind->value}.";

                continue;
            }

            foreach ([$field, ...$set->variantsOf($field->id())] as $target) {
                foreach ($target->slots as $slot) {
                    $text = $slot->format->render($value);
                    if ($text === null) {
                        $problems[] = "{$label}: “{$value->value}” cannot be written as {$slot->format->name()}.";

                        continue;
                    }
                    if (! $this->readsBack($slot->format, $text, $value)) {
                        $problems[] = "{$label}: “{$text}” does not read back as the value entered.";

                        continue;
                    }
                    $fills[] = new Fill($target->id(), $slot->occurrence, $text, $slot->format->name());
                }
            }
        }

        return new FillPlan($fills, $problems);
    }

    private function readsBack(ValueFormat $format, string $text, TypedValue $value): bool
    {
        $read = $format->parse($text);
        if ($value->kind === ValueKind::Text) {
            return $read !== null && FieldGrouper::key($read->value) === FieldGrouper::key($value->value);
        }

        return $read !== null && $read->equals($value);
    }
}
