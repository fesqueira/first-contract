<?php

namespace App\Services\Formats;

/** An amount in figures: "$956,200.00" (with cents) or "$638,000" (without). */
final readonly class MoneyFiguresFormat implements ValueFormat
{
    public function __construct(private bool $withCents) {}

    public function name(): string
    {
        return 'money:figures:'.($this->withCents ? 'cents' : 'whole');
    }

    public function kind(): ValueKind
    {
        return ValueKind::Money;
    }

    public function parse(string $text): ?TypedValue
    {
        if (! preg_match('/^\$(\d{1,3}(?:,\d{3})*)(?:\.(\d{2}))?$/', $text, $m)) {
            return null;
        }
        $value = TypedValue::money((int) str_replace(',', '', $m[1]) * 100 + (int) ($m[2] ?? 0));

        return $this->render($value) === $text ? $value : null;
    }

    public function render(TypedValue $value): ?string
    {
        if ($value->kind !== ValueKind::Money) {
            return null;
        }
        $cents = $value->cents() % 100;
        if (! $this->withCents && $cents !== 0) {
            return null;
        }

        return '$'.number_format(intdiv($value->cents(), 100)).($this->withCents ? sprintf('.%02d', $cents) : '');
    }

    public function jsonSerialize(): string
    {
        return $this->name();
    }
}
