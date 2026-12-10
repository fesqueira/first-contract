<?php

namespace App\Services\Ready;

use App\Services\Formats\Fill;
use App\Services\Mapping\FieldKind;
use App\Services\Templates\StoredTemplate;

/**
 * T33: names, numbers and amounts of the earlier contracts that are still in this one. Every value an
 * earlier contract had in a field is looked for, in every way it was written, unless it is also one of
 * this job's values or part of the approved legal text (where it belongs).
 */
final class LeftoverValues
{
    private const SHORTEST = 4;

    /**
     * @param  list<Fill>  $fills  what this job writes, in every place
     * @param  array<string, string>  $texts  the text to search, by where it is (body, header, footer, file details)
     * @return list<array{value: string, document: string, where: string}>
     */
    public function find(StoredTemplate $template, array $fills, array $texts): array
    {
        $current = array_map(fn (Fill $fill) => mb_strtolower($fill->text), $fills);
        $approved = mb_strtolower(implode("\n", array_map(
            fn (array $p) => preg_replace('/\{\{[A-Z]\d+\}\}/', "\n", $p['text']),
            $template->text,
        )));

        $old = [];
        foreach ($template->fields->fields as $field) {
            if ($field->mapped->kind === FieldKind::Constant) {
                continue;
            }
            foreach ($field->slots as $slot) {
                foreach ($slot->occurrence->locations as $document => $location) {
                    $value = trim((string) $location?->text);
                    $key = mb_strtolower($value);
                    if (mb_strlen($value) < self::SHORTEST || isset($old[$key]) || str_contains($approved, $key)) {
                        continue;
                    }
                    foreach ($current as $text) {
                        if (str_contains($text, $key)) {
                            continue 2;
                        }
                    }
                    $old[$key] = ['value' => $value, 'document' => $template->documents[$document]['name']];
                }
            }
        }

        $found = [];
        foreach ($old as $candidate) {
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($candidate['value'], '/').'(?![\p{L}\p{N}])/iu';
            foreach ($texts as $where => $text) {
                if (preg_match($pattern, $text)) {
                    $found[] = [...$candidate, 'where' => $where];
                }
            }
        }

        return $found;
    }
}
