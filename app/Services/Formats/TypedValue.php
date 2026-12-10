<?php

namespace App\Services\Formats;

use DateTimeImmutable;

/**
 * A value stored by meaning, not by spelling: a date as 2026-07-13, money as whole cents
 * (never a float), a percentage as a decimal number, text as written. Every spelling in the
 * contract is produced from it.
 */
final readonly class TypedValue
{
    private function __construct(
        public ValueKind $kind,
        /** Y-m-d for dates, cents for money, a decimal number ("10", "12.5") for percentages, the text itself for text. */
        public string $value,
    ) {}

    public static function text(string $text): self
    {
        return new self(ValueKind::Text, $text);
    }

    public static function date(DateTimeImmutable $date): self
    {
        return new self(ValueKind::Date, $date->format('Y-m-d'));
    }

    public static function money(int $cents): self
    {
        if ($cents < 0) {
            throw new \InvalidArgumentException('Amounts cannot be negative.');
        }

        return new self(ValueKind::Money, (string) $cents);
    }

    public static function percent(string $number): self
    {
        if (! preg_match('/^\d+(\.\d+)?$/', $number)) {
            throw new \InvalidArgumentException("“{$number}” is not a percentage.");
        }
        [$whole, $fraction] = explode('.', $number.'.');
        $whole = ltrim($whole, '0') ?: '0';
        $fraction = rtrim($fraction, '0');

        return new self(ValueKind::Percent, $whole.($fraction !== '' ? '.'.$fraction : ''));
    }

    public function cents(): int
    {
        return (int) $this->value;
    }

    public function dateTime(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->value);
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->value === $other->value;
    }
}
