<?php

namespace App\Services\Docx\Alignment;

/**
 * The form of a paragraph's text used for comparing: whitespace collapsed,
 * curly quotes straightened, and a leading clause or article number removed,
 * so spacing, typography and renumbering are not counted as differences.
 */
final class ComparisonText
{
    private const QUOTES = ['“' => '"', '”' => '"', '„' => '"', '″' => '"', '‘' => "'", '’' => "'", '‚' => "'", '′' => "'"];

    /*
     * "ARTICLE 4. ", "Section IV – ", "4.1 ", "4. " followed by a capital letter or quote.
     * The capital is required so "3.5 percent…" keeps its number.
     */
    private const LEADING_NUMBER = '/^(?:(?i:ARTICLE|SECTION)\s+(?:\d+|(?i:[IVXLCDM]+))\b\s*[.:\-–—]?\s*|\d+\.(?:\d+\.?)*\s+)(?=[\p{Lu}"(])/u';

    public static function of(string $text): string
    {
        $text = strtr($text, self::QUOTES);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return (string) preg_replace(self::LEADING_NUMBER, '', $text, 1);
    }
}
