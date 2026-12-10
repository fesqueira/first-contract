<?php

namespace App\Services\Formats;

/**
 * An amount in words: "Nine Hundred Fifty-Six Thousand Two Hundred and 00/100 Dollars" (cents as a
 * fraction) or "Six Hundred Dollars" (whole dollars only), in title case, lowercase or capitals.
 */
final readonly class MoneyWordsFormat implements ValueFormat
{
    public function __construct(private Casing $casing, private bool $withCents) {}

    public function name(): string
    {
        return 'money:words:'.$this->casing->value.':'.($this->withCents ? 'cents' : 'whole');
    }

    public function kind(): ValueKind
    {
        return ValueKind::Money;
    }

    public function parse(string $text): ?TypedValue
    {
        $pattern = $this->withCents ? '/^(.+) and (\d{2})\/100 dollars$/u' : '/^(.+) dollars$/u';
        if (! preg_match($pattern, mb_strtolower($text), $m)) {
            return null;
        }
        $dollars = NumberWords::toNumber($m[1]);
        if ($dollars === null) {
            return null;
        }
        $value = TypedValue::money($dollars * 100 + (int) ($m[2] ?? 0));

        return $this->render($value) === $text ? $value : null;
    }

    public function render(TypedValue $value): ?string
    {
        if ($value->kind !== ValueKind::Money || intdiv($value->cents(), 100) > NumberWords::MAX) {
            return null;
        }
        $cents = $value->cents() % 100;
        if (! $this->withCents && $cents !== 0) {
            return null;
        }
        $words = NumberWords::toWords(intdiv($value->cents(), 100));

        return $this->casing->apply($words.($this->withCents ? sprintf(' and %02d/100', $cents) : '').' dollars');
    }

    public function jsonSerialize(): string
    {
        return $this->name();
    }
}
