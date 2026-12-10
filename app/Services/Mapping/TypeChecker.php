<?php

namespace App\Services\Mapping;

/**
 * Whether values look like what a catalog field holds: dates for date fields, amounts in figures
 * for currency, street addresses for address fields, a percentage ("10%", "ten percent (10%)") for
 * percent fields. Text fields take anything that is not one of those. Long text (the scope
 * description) is only for whole prose paragraphs.
 */
final class TypeChecker
{
    private const MONTH = '(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)';

    /** @param  list<string>  $values */
    public function accepts(CatalogField $field, array $values): bool
    {
        foreach ($values as $value) {
            $kind = $this->kindOf($value);
            $ok = match ($field->type) {
                'date', 'currency', 'address', 'percent' => $kind === $field->type,
                'long_text' => false,
                default => $kind === 'text',
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** date, currency, address, percent or text. */
    public function kindOf(string $value): string
    {
        $value = trim($value, " \t.,;");

        return match (true) {
            (bool) preg_match('/^'.self::MONTH.'\.?\s+\d{1,2},?\s+\d{4}$/iu', $value),
            (bool) preg_match('/^\d{1,2}\/\d{1,2}\/(\d{2}|\d{4})$/', $value),
            (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) => 'date',
            (bool) preg_match('/^\$\s?\d{1,3}(,\d{3})*(\.\d{2})?$|^\$\s?\d+(\.\d{2})?$/', $value) => 'currency',
            (bool) preg_match('/^\d+[A-Za-z]?\s+\S.*,\s*[A-Za-z .]+,?\s+[A-Z]{2}\s+\d{5}(-\d{4})?$/u', $value) => 'address',
            (bool) preg_match('/^\d+(\.\d+)?\s?%$|^[\p{L}\s-]+\s+percent\s*\(\d+(\.\d+)?\s?%\)$|^\d+(\.\d+)?\s+percent$/iu', $value) => 'percent',
            default => 'text',
        };
    }
}
