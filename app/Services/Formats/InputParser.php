<?php

namespace App\Services\Formats;

use DateTimeImmutable;

/**
 * Reads what a person types into a typed value: "$638,000", "638000.50", "July 13, 2026",
 * "7/13/2026", "2026-07-13", "5", "5%", "five percent". Null when it cannot be read: the form
 * asks again instead of guessing.
 */
final class InputParser
{
    private const DATE_PATTERNS = ['Y-m-d', 'F j, Y', 'F j Y', 'M j, Y', 'M j Y', 'M. j, Y', 'n/j/Y', 'm/d/Y'];

    public function parse(ValueKind $kind, string $input): ?TypedValue
    {
        $input = trim(preg_replace('/\s+/u', ' ', $input));
        if ($input === '') {
            return null;
        }

        return match ($kind) {
            ValueKind::Text => TypedValue::text($input),
            ValueKind::Date => $this->date($input),
            ValueKind::Money => $this->money($input),
            ValueKind::Percent => $this->percent($input),
        };
    }

    private function date(string $input): ?TypedValue
    {
        foreach (self::DATE_PATTERNS as $pattern) {
            $date = DateTimeImmutable::createFromFormat('!'.$pattern, $input);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return TypedValue::date($date);
            }
        }

        return null;
    }

    private function money(string $input): ?TypedValue
    {
        if (! preg_match('/^\$?\s?(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?$/', $input, $m)) {
            return null;
        }

        return TypedValue::money((int) str_replace(',', '', $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0'));
    }

    private function percent(string $input): ?TypedValue
    {
        if (preg_match('/^(\d+(?:\.\d+)?)\s?(%|percent)?$/i', $input, $m)) {
            return TypedValue::percent($m[1]);
        }
        if (preg_match('/^(.+?) percent$/i', $input, $m) && ($number = NumberWords::toNumber($m[1])) !== null) {
            return TypedValue::percent((string) $number);
        }

        return null;
    }
}
