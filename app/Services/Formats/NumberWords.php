<?php

namespace App\Services\Formats;

/**
 * Whole numbers to English words and back ("nine hundred fifty-six thousand two hundred").
 * American style: hyphens between tens and units, no "and" inside the number.
 */
final class NumberWords
{
    private const ONES = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
        'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = [2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty', 6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety'];

    private const SCALES = [1_000_000_000 => 'billion', 1_000_000 => 'million', 1_000 => 'thousand'];

    public const MAX = 999_999_999_999;

    public static function toWords(int $number): string
    {
        if ($number < 0 || $number > self::MAX) {
            throw new \InvalidArgumentException("{$number} cannot be written in words.");
        }
        if ($number === 0) {
            return 'zero';
        }

        $parts = [];
        foreach (self::SCALES as $scale => $name) {
            if ($number >= $scale) {
                $parts[] = self::belowThousand(intdiv($number, $scale)).' '.$name;
                $number %= $scale;
            }
        }
        if ($number > 0) {
            $parts[] = self::belowThousand($number);
        }

        return implode(' ', $parts);
    }

    /** The number the words say, or null when they are not a number written this way. */
    public static function toNumber(string $words): ?int
    {
        $tokens = preg_split('/[\s-]+/u', mb_strtolower(trim($words)), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === []) {
            return null;
        }
        $small = array_flip(self::ONES) + array_map(fn (int $digit) => $digit * 10, array_flip(self::TENS));
        $scales = array_flip(self::SCALES);

        $total = $current = 0;
        foreach ($tokens as $token) {
            if (isset($small[$token])) {
                $current += $small[$token];
            } elseif ($token === 'hundred' && $current > 0) {
                $current *= 100;
            } elseif (isset($scales[$token]) && $current > 0) {
                $total += $current * $scales[$token];
                $current = 0;
            } else {
                return null;
            }
        }
        $number = $total + $current;

        // Only the canonical spelling counts: "one hundred one", not "hundred one" or "five five".
        return str_replace('-', ' ', self::toWords($number)) === implode(' ', $tokens) ? $number : null;
    }

    private static function belowThousand(int $number): string
    {
        $parts = [];
        if ($number >= 100) {
            $parts[] = self::ONES[intdiv($number, 100)].' hundred';
            $number %= 100;
        }
        if ($number >= 20) {
            $parts[] = self::TENS[intdiv($number, 10)].($number % 10 ? '-'.self::ONES[$number % 10] : '');
        } elseif ($number > 0) {
            $parts[] = self::ONES[$number];
        }

        return implode(' ', $parts);
    }
}
