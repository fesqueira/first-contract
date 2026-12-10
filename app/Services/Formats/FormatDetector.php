<?php

namespace App\Services\Formats;

/**
 * Finds the format a place in the contracts uses: the first known format that writes the text of
 * every file exactly. Returns nothing when no format does (names, numbers like NB-2026-031): that
 * place is text.
 */
final class FormatDetector
{
    public function __construct(private readonly FormatCatalog $formats = new FormatCatalog) {}

    /**
     * @param  list<string>  $texts  one per document
     * @return array{format: ValueFormat, values: list<TypedValue>}|null
     */
    public function detect(array $texts): ?array
    {
        foreach ($this->formats->typed() as $format) {
            $values = [];
            foreach ($texts as $text) {
                $value = $format->parse($text);
                if ($value === null) {
                    continue 2;
                }
                $values[] = $value;
            }

            return ['format' => $format, 'values' => $values];
        }

        return null;
    }
}
