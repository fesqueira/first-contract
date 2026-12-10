<?php

namespace App\Services\Docx\Alignment;

use App\Services\Docx\Data\Paragraph;

/**
 * Finds the paragraphs that open an article, and the title used to match the
 * same article across documents. The number is left out of the title, so
 * renumbered articles still match.
 */
final class HeadingDetector
{
    private const ARTICLE = '/^(?:ARTICLE|SECTION)\s+(\d+|[IVXLCDM]+)\b\s*[.:\-–—]?\s*(.*)$/iu';

    private const MAX_TITLE_WORDS = 12;

    public static function title(Paragraph $paragraph): ?string
    {
        $text = self::clean($paragraph->text);
        if ($text === '') {
            return null;
        }

        if (preg_match(self::ARTICLE, $text, $match)) {
            $rest = $match[2];
            if ($rest === '') {
                return mb_strtoupper('Article '.$match[1]);
            }

            // "Article 4 of the prime contract applies…" is a sentence, not a heading.
            return self::startsLowercase($rest) || self::wordCount($rest) > self::MAX_TITLE_WORDS ? null : self::titleCase($rest);
        }

        if ($paragraph->styleId !== null && preg_match('/^heading\s*\d+$/i', $paragraph->styleId)) {
            $rest = preg_replace('/^(?:\d+(?:\.\d+)*|[IVXLCDM]+)[.):\-–—]?\s+/u', '', $text);

            return self::wordCount($rest) > self::MAX_TITLE_WORDS ? null : self::titleCase($rest);
        }

        return null;
    }

    /** True for the paragraph that opens the signature block. */
    public static function startsSignatureBlock(Paragraph $paragraph): bool
    {
        return (bool) preg_match('/^IN\s+WITNESS\s+WHEREOF\b/iu', self::clean($paragraph->text));
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function titleCase(string $text): string
    {
        return mb_strtoupper(rtrim($text, ' .:;'));
    }

    private static function startsLowercase(string $text): bool
    {
        $first = mb_substr($text, 0, 1);

        return $first !== mb_strtoupper($first);
    }

    private static function wordCount(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }
}
