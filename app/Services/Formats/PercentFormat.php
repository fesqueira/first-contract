<?php

namespace App\Services\Formats;

/**
 * A percentage: "ten percent (10%)" (words and figures), "10%" or "10 percent".
 * Words can only write whole percentages.
 */
final readonly class PercentFormat implements ValueFormat
{
    public const WORDS_AND_FIGURES = 'words_figures';

    public const FIGURES = 'figures';

    public const FIGURES_WORD = 'figures_word';

    public function __construct(private string $style, private Casing $casing = Casing::Lower) {}

    public function name(): string
    {
        return 'percent:'.$this->style.($this->style === self::WORDS_AND_FIGURES ? ':'.$this->casing->value : '');
    }

    public function kind(): ValueKind
    {
        return ValueKind::Percent;
    }

    public function parse(string $text): ?TypedValue
    {
        $number = match ($this->style) {
            self::FIGURES => preg_match('/^(\d+(?:\.\d+)?)%$/', $text, $m) ? $m[1] : null,
            self::FIGURES_WORD => preg_match('/^(\d+(?:\.\d+)?) percent$/', $text, $m) ? $m[1] : null,
            default => (function () use ($text) {
                $parts = self::wordsAndFigures($text);

                return $parts && $parts[0] !== null && (string) $parts[0] === $parts[1] ? $parts[1] : null;
            })(),
        };
        if ($number === null) {
            return null;
        }
        $value = TypedValue::percent($number);

        return $this->render($value) === $text ? $value : null;
    }

    public function render(TypedValue $value): ?string
    {
        if ($value->kind !== ValueKind::Percent) {
            return null;
        }

        return match ($this->style) {
            self::FIGURES => $value->value.'%',
            self::FIGURES_WORD => $value->value.' percent',
            default => ctype_digit($value->value) && (int) $value->value <= NumberWords::MAX
                ? $this->casing->apply(NumberWords::toWords((int) $value->value).' percent').' ('.$value->value.'%)'
                : null,
        };
    }

    /**
     * The two halves of "ten percent (10%)": the number the words say (null when they are not a
     * number) and the figures. Null when the text is not written that way.
     *
     * @return array{0: ?int, 1: string}|null
     */
    public static function wordsAndFigures(string $text): ?array
    {
        if (! preg_match('/^(.+?) percent \((\d+(?:\.\d+)?)%\)$/iu', trim($text), $m)) {
            return null;
        }

        return [NumberWords::toNumber($m[1]), $m[2]];
    }

    public function jsonSerialize(): string
    {
        return $this->name();
    }
}
