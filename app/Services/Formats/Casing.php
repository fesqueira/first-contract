<?php

namespace App\Services\Formats;

/**
 * How words are capitalised: "Fifty-Six Thousand", "fifty-six thousand", "FIFTY-SIX THOUSAND".
 */
enum Casing: string
{
    case Title = 'title';
    case Lower = 'lower';
    case Upper = 'upper';

    public function apply(string $text): string
    {
        return match ($this) {
            self::Lower => mb_strtolower($text),
            self::Upper => mb_strtoupper($text),
            // Every word and every part after a hyphen, but not the connector "and".
            self::Title => preg_replace_callback('/(?<![\p{L}])(\p{L})(\p{L}*)/u', fn ($m) => $m[0] === 'and' ? 'and' : mb_strtoupper($m[1]).$m[2], mb_strtolower($text)),
        };
    }
}
