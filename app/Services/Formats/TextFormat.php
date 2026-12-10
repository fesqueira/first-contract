<?php

namespace App\Services\Formats;

/** Text as written, or in capitals (the company name in the signature block). */
final readonly class TextFormat implements ValueFormat
{
    public function __construct(private bool $capitals = false) {}

    public function name(): string
    {
        return 'text:'.($this->capitals ? 'capitals' : 'as_written');
    }

    public function kind(): ValueKind
    {
        return ValueKind::Text;
    }

    public function parse(string $text): ?TypedValue
    {
        return TypedValue::text($text);
    }

    public function render(TypedValue $value): ?string
    {
        if ($value->kind !== ValueKind::Text) {
            return null;
        }

        return $this->capitals ? mb_strtoupper($value->value) : $value->value;
    }

    public function jsonSerialize(): string
    {
        return $this->name();
    }
}
