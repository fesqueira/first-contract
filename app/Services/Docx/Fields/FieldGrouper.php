<?php

namespace App\Services\Docx\Fields;

/**
 * Groups occurrences that hold the same values into one field.
 *
 * Two occurrences belong together when every document has the same value in both,
 * ignoring case, spacing, curly quotes and trailing punctuation. So the company
 * name in the opening paragraph, the notices clause, the capitalised signature
 * block and the footer become one field. Different spellings of the same value
 * ("March 9, 2026" and "03/09/2026") stay separate fields here.
 */
final class FieldGrouper
{
    /**
     * @param  list<FieldOccurrence>  $occurrences
     * @return list<Field>
     */
    public function group(array $occurrences): array
    {
        $groups = [];
        foreach ($occurrences as $occurrence) {
            $groups[implode("\u{1F}", array_map(self::key(...), $occurrence->values()))][] = $occurrence;
        }

        $fields = [];
        foreach (array_values($groups) as $i => $members) {
            $values = $this->displayValues($members);
            $fields[] = new Field(
                'F'.($i + 1),
                $values,
                array_map(fn (FieldOccurrence $o) => $o->values() !== $values && $this->isCapitals($o) ? $o->asUppercase() : $o, $members),
            );
        }

        return $fields;
    }

    public static function key(string $value): string
    {
        $value = strtr($value, ['“' => '"', '”' => '"', '‘' => "'", '’' => "'"]);
        $value = preg_replace('/\s+/u', ' ', mb_strtolower(trim($value)));

        return rtrim($value, ' .,;:');
    }

    /**
     * @param  non-empty-list<FieldOccurrence>  $members
     * @return list<string>
     */
    private function displayValues(array $members): array
    {
        foreach ($members as $occurrence) {
            if (! $this->isCapitals($occurrence)) {
                return $occurrence->values();
            }
        }

        return $members[0]->values();
    }

    /** Every value has letters and all of them are capitals. */
    private function isCapitals(FieldOccurrence $occurrence): bool
    {
        foreach ($occurrence->values() as $value) {
            if (! preg_match('/\p{L}/u', $value) || mb_strtoupper($value) !== $value) {
                return false;
            }
        }

        return true;
    }
}
