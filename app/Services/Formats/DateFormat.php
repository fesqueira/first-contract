<?php

namespace App\Services\Formats;

use DateTimeImmutable;

/** A date written with a PHP date pattern: "F j, Y" (March 9, 2026), "m/d/Y" (03/09/2026)… */
final readonly class DateFormat implements ValueFormat
{
    public function __construct(private string $pattern) {}

    public function name(): string
    {
        return 'date:'.$this->pattern;
    }

    public function kind(): ValueKind
    {
        return ValueKind::Date;
    }

    public function parse(string $text): ?TypedValue
    {
        $date = DateTimeImmutable::createFromFormat('!'.$this->pattern, $text);
        if ($date === false || $date->format($this->pattern) !== $text) {
            return null;
        }

        return TypedValue::date($date);
    }

    public function render(TypedValue $value): ?string
    {
        return $value->kind === ValueKind::Date ? $value->dateTime()->format($this->pattern) : null;
    }

    public function jsonSerialize(): string
    {
        return $this->name();
    }
}
