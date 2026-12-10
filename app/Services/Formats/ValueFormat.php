<?php

namespace App\Services\Formats;

/**
 * One way of writing a typed value ("March 9, 2026", "03/09/2026", "$956,200.00").
 * parse() only accepts text this format would write exactly that way, so a format that
 * parses every file's text is proven to be the one the files use.
 */
interface ValueFormat extends \JsonSerializable
{
    /** Stable name, e.g. "date:F j, Y"; FormatCatalog::byName() turns it back into the format. */
    public function name(): string;

    public function kind(): ValueKind;

    public function parse(string $text): ?TypedValue;

    /** The value written in this format, or null when the format cannot write it (cents in a format without cents). */
    public function render(TypedValue $value): ?string;
}
