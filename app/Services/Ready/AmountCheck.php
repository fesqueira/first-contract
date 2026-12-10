<?php

namespace App\Services\Ready;

use App\Services\Docx\Data\DocxDocument;
use App\Services\Formats\NumberWords;
use App\Services\Formats\TypedValue;

/**
 * Item 2: the amount in words says the same as the amount in figures. Both are read back from the
 * contract file itself ("Six Hundred Thirty-Eight Thousand and 00/100 Dollars ($638,000.00)"), turned
 * into numbers by code, and compared with each other and with the amount Renee entered.
 */
final class AmountCheck
{
    private const NUMBER_WORDS = 'zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty|sixty|seventy|eighty|ninety|hundred|thousand|million|billion';

    public function check(DocxDocument $contract, ?TypedValue $amount, bool $hasWords): CheckResult
    {
        $words = '/\b((?:(?:'.self::NUMBER_WORDS.')(?:[\s-]+))+)(?:and\s+(\d{2})\/100\s+)?dollars\b/iu';
        $figures = '/\$\s?(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{2}))?/u';
        $passed = [];
        $problems = [];
        $found = 0;

        foreach ($contract->stories as $story) {
            foreach ($story->paragraphs as $paragraph) {
                if (! preg_match_all($words, $paragraph->text, $spelled, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                preg_match_all($figures, $paragraph->text, $numbers, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
                foreach ($spelled as $match) {
                    $found++;
                    $text = trim($match[0][0]);
                    $dollars = NumberWords::toNumber(trim($match[1][0]));
                    if ($dollars === null) {
                        $problems[] = "“{$text}” is not an amount written correctly in words.";

                        continue;
                    }
                    $cents = $dollars * 100 + (int) ($match[2][0] ?? 0);
                    $figure = $this->nearest($numbers, $match[0][1] + strlen($match[0][0]));
                    if ($figure === null) {
                        $problems[] = "“{$text}” has no amount in figures next to it.";
                    } elseif ($figure[1] !== $cents) {
                        $problems[] = "“{$text}” does not say the same as {$figure[0]}.";
                    } elseif ($amount !== null && $amount->cents() !== $cents) {
                        $problems[] = "{$figure[0]} is not the amount entered for this job.";
                    } else {
                        $passed[] = "“{$text}” = {$figure[0]}";
                    }
                }
            }
        }
        if ($found === 0 && $hasWords) {
            $problems[] = 'The amount in words could not be found in the contract.';
        }
        if ($found === 0 && ! $hasWords) {
            $passed[] = 'This contract does not write the amount in words.';
        }

        return new CheckResult('amount', 'The amount in words matches the amount in figures', $problems === [] ? $passed : [], $problems);
    }

    /**
     * The amount in figures closest after the words, as in "… Dollars ($638,000.00)".
     *
     * @return array{0: string, 1: int}|null the figures as written, and in cents
     */
    private function nearest(array $numbers, int $after): ?array
    {
        $best = null;
        foreach ($numbers as $number) {
            $distance = abs($number[0][1] - $after);
            if ($best === null || $distance < $best[2]) {
                $cents = (int) str_replace(',', '', $number[1][0]) * 100 + (int) ($number[2][0] ?? 0);
                $best = [$number[0][0], $cents, $distance];
            }
        }

        return $best === null ? null : [$best[0], $best[1]];
    }
}
