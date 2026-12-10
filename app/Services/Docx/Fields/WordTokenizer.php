<?php

namespace App\Services\Docx\Fields;

/**
 * Splits text into words (anything between whitespace), keeping where each one sits.
 */
final class WordTokenizer
{
    /**
     * @return list<array{text: string, start: int, end: int}> offsets in UTF-8 characters, end exclusive
     */
    public static function tokens(string $text): array
    {
        preg_match_all('/\S+/u', $text, $matches, PREG_OFFSET_CAPTURE);

        $tokens = [];
        foreach ($matches[0] as [$word, $byteOffset]) {
            $start = mb_strlen(substr($text, 0, $byteOffset));
            $tokens[] = ['text' => $word, 'start' => $start, 'end' => $start + mb_strlen($word)];
        }

        return $tokens;
    }
}
