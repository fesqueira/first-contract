<?php

namespace App\Services\Formats;

/**
 * Every format the product knows. Detection tries them in this order; the first one that
 * writes every file's text exactly is the one used. Numeric dates are month first (US contracts).
 */
final class FormatCatalog
{
    private const DATE_PATTERNS = ['F j, Y', 'F jS, Y', 'M j, Y', 'M. j, Y', 'm/d/Y', 'n/j/Y', 'm/d/y', 'n/j/y', 'Y-m-d', 'j F Y'];

    /** @return list<ValueFormat> formats for numbers and dates, the ones detection tries */
    public function typed(): array
    {
        return [
            ...array_map(fn (string $pattern) => new DateFormat($pattern), self::DATE_PATTERNS),
            new MoneyFiguresFormat(true),
            new MoneyFiguresFormat(false),
            ...array_map(fn (Casing $c) => new MoneyWordsFormat($c, true), Casing::cases()),
            ...array_map(fn (Casing $c) => new MoneyWordsFormat($c, false), Casing::cases()),
            ...array_map(fn (Casing $c) => new PercentFormat(PercentFormat::WORDS_AND_FIGURES, $c), Casing::cases()),
            new PercentFormat(PercentFormat::FIGURES),
            new PercentFormat(PercentFormat::FIGURES_WORD),
        ];
    }

    public function byName(string $name): ValueFormat
    {
        foreach ([...$this->typed(), new TextFormat(false), new TextFormat(true)] as $format) {
            if ($format->name() === $name) {
                return $format;
            }
        }

        throw new \InvalidArgumentException("Unknown format “{$name}”.");
    }
}
