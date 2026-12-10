<?php

namespace App\Services\Formats;

/**
 * Links fields that are the same value written differently: the signature date "03/09/2026" is the
 * effective date "March 9, 2026", the amount in words is the amount in figures.
 *
 *  - Only fields of the same kind with the same value in every file are linked (one file is not proof).
 *  - Two fields whose catalog codes are both of that kind (effective date and start date) are never
 *    linked, even when their values match: they are different facts that happen to be equal.
 *  - The field kept is the one whose code is of that kind (the amount in figures), else a field with
 *    a code, else the first. The others become its variants.
 */
final class VariantLinker
{
    /**
     * @param  list<FormattedField>  $fields
     * @return list<FormattedField>
     */
    public function link(array $fields): array
    {
        $groups = [];
        foreach ($fields as $i => $field) {
            if ($field->kind !== ValueKind::Text) {
                $groups[$field->kind->value.'|'.implode('|', array_map(fn (TypedValue $v) => $v->value, $field->values))][] = $i;
            }
        }

        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }
            $native = array_values(array_filter($members, fn (int $i) => $fields[$i]->isNative()));
            if (count($native) > 1) {
                continue;
            }
            $coded = array_values(array_filter($members, fn (int $i) => $fields[$i]->mapped->code !== null));
            $primary = $native[0] ?? $coded[0] ?? $members[0];
            foreach ($members as $i) {
                if ($i !== $primary) {
                    $fields[$i] = $fields[$i]->asVariantOf($fields[$primary]->id());
                }
            }
        }

        return $fields;
    }
}
