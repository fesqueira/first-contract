<?php

namespace App\Services\Docx\Alignment;

/**
 * Whether a differing piece of text looks like a value (a name, number, date or
 * amount) rather than ordinary wording. Deliberately strict: anything unclear
 * counts as wording, and the AI step (T13) decides about per-contract prose.
 */
final class ValuePattern
{
    private const NUMBER_WORDS = [
        'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
        'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen',
        'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety',
        'hundred', 'thousand', 'million', 'billion',
        'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth',
    ];

    private const MONTHS = [
        'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december',
        'jan', 'feb', 'mar', 'apr', 'jun', 'jul', 'aug', 'sep', 'sept', 'oct', 'nov', 'dec',
    ];

    /** Words allowed between the words of a name ("Metal Framing and Drywall", "Palmetto Drywall & Framing"). */
    private const CONNECTORS = ['and', 'of', 'the', 'for', 'at', 'in', 'on', '&', 'de', 'da', 'do', 'dos', 'das', 'e', 'y'];

    private const EDGE_PUNCTUATION = " \t,.;:!?()[]{}\"'“”‘’";

    /**
     * @param  list<string>  $words
     */
    public static function matches(array $words): bool
    {
        if ($words === []) {
            return true;
        }
        if (preg_match('/[\p{N}$%]/u', implode(' ', $words))) {
            return true;
        }

        $hasValueWord = false;
        foreach ($words as $word) {
            $word = trim($word, self::EDGE_PUNCTUATION);
            if ($word === '' || self::isConnector($word)) {
                continue;
            }
            // Digits were handled above, so a word without letters here is stray punctuation ("–"): wording.
            if (self::isOrdinaryWord($word) || ! preg_match('/\p{L}/u', $word)) {
                return false;
            }
            $hasValueWord = true;
        }

        return $hasValueWord;
    }

    /**
     * A word of ordinary wording: not a connector, number, number word, month or capitalised word.
     * Edge punctuation is ignored; punctuation alone is not a word.
     */
    public static function isOrdinaryWord(string $word): bool
    {
        $word = trim($word, self::EDGE_PUNCTUATION);
        if ($word === '' || self::isConnector($word) || preg_match('/[\p{N}$%]/u', $word) || ! preg_match('/\p{L}/u', $word)) {
            return false;
        }
        $lower = mb_strtolower($word);

        return ! self::isNumberWord($lower) && ! in_array($lower, self::MONTHS, true) && ! self::isCapitalised($word);
    }

    private static function isConnector(string $word): bool
    {
        return in_array(mb_strtolower($word), self::CONNECTORS, true);
    }

    private static function isNumberWord(string $lower): bool
    {
        foreach (explode('-', $lower) as $part) {
            if (! in_array($part, self::NUMBER_WORDS, true)) {
                return false;
            }
        }

        return true;
    }

    private static function isCapitalised(string $word): bool
    {
        $first = mb_substr($word, 0, 1);

        return $first !== mb_strtolower($first);
    }
}
