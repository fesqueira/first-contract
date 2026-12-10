<?php

namespace App\Services\Mapping;

/**
 * Lowercase words without punctuation: how cues, contexts and retrieval queries are compared.
 */
final class Words
{
    /** @return list<string> */
    public static function of(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $matches);

        return $matches[0];
    }
}
