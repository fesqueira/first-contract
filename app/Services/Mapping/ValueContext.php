<?php

namespace App\Services\Mapping;

/**
 * The words around one occurrence of a value, as the cues and the AI see them.
 */
final readonly class ValueContext
{
    public function __construct(
        /** Heading, table column header and row label, label, then the paragraph text up to the value. */
        public string $before,
        public string $value,
        /** Paragraph text after the value, up to the next value. */
        public string $after,
    ) {}

    /** "… before ⟦value⟧ after …", for the AI. */
    public function asText(int $width = 160): string
    {
        $before = mb_strlen($this->before) > $width ? '…'.mb_substr($this->before, -$width) : $this->before;
        $after = mb_strlen($this->after) > $width ? mb_substr($this->after, 0, $width).'…' : $this->after;

        return trim($before).' ⟦'.$this->value.'⟧ '.trim($after);
    }
}
