<?php

namespace App\Services\Formats;

use App\Services\Docx\Fields\FieldOccurrence;

/**
 * Flags values that contradict each other inside an uploaded contract, before anything is copied
 * from it:
 *
 *  - error: a percentage whose words and figures disagree ("ten percent (5%)").
 *  - error: an amount in words followed by figures that say another amount ("… Dollars ($412,750.00)").
 *  - check: two fields that are equal in every other file but differ in this one (the signature date
 *    of one contract does not match its effective date). Fields whose codes are both of that kind
 *    (start date and effective date) are different facts and are not compared.
 */
final class DivergenceChecker
{
    public function __construct(private readonly FormatDetector $detector = new FormatDetector) {}

    /** @return list<Divergence> */
    public function check(FormattedSet $set): array
    {
        $errors = [...$this->percentages($set), ...$this->wordsAndFigures($set)];

        // A pair already reported as a contradiction is not reported again as "worth a look".
        $reported = array_map(fn (Divergence $d) => $d->document.':'.implode(',', $d->fields), $errors);
        $checks = array_filter($this->nearlyLinked($set), fn (Divergence $d) => ! in_array($d->document.':'.implode(',', $d->fields), $reported, true)
            && ! in_array($d->document.':'.implode(',', array_reverse($d->fields)), $reported, true));

        return [...$errors, ...array_values($checks)];
    }

    /** @return list<Divergence> */
    private function percentages(FormattedSet $set): array
    {
        $found = [];
        foreach ($set->fields as $field) {
            foreach ($field->slots as $slot) {
                foreach ($slot->occurrence->locations as $d => $location) {
                    $parts = PercentFormat::wordsAndFigures($location->text);
                    if ($parts && $parts[0] !== null && (string) $parts[0] !== TypedValue::percent($parts[1])->value) {
                        $found[] = new Divergence($d, [$field->id()], "“{$location->text}”: the words say {$parts[0]}%, the figures {$parts[1]}%.", 'error');
                    }
                }
            }
        }

        return $found;
    }

    /** @return list<Divergence> */
    private function wordsAndFigures(FormattedSet $set): array
    {
        $places = [];
        foreach ($set->fields as $field) {
            foreach ($field->slots as $slot) {
                $places[] = [$field, $slot->occurrence];
            }
        }

        $found = [];
        foreach ($places as [$wordsField, $words]) {
            foreach ($places as [$figuresField, $figures]) {
                if ($words->row !== $figures->row || ! $this->isWordsThenFigures($words, $figures)) {
                    continue;
                }
                foreach ($words->locations as $d => $location) {
                    $inWords = $this->moneyIn($location->text, words: true);
                    $inFigures = $this->moneyIn($figures->locations[$d]->text, words: false);
                    if ($inWords && $inFigures && ! $inWords->equals($inFigures)) {
                        $found[] = new Divergence($d, [$wordsField->id(), $figuresField->id()], "The amount in words (“{$location->text}”) does not match the figures ({$figures->locations[$d]->text}).", 'error');
                    }
                }
            }
        }

        return $found;
    }

    /** @return list<Divergence> */
    private function nearlyLinked(FormattedSet $set): array
    {
        $count = count($set->documents);
        if ($count < 3) {
            return [];
        }
        $typed = array_values(array_filter($set->fields, fn (FormattedField $f) => $f->kind !== ValueKind::Text));

        $found = [];
        foreach ($typed as $a => $first) {
            foreach (array_slice($typed, $a + 1) as $second) {
                if ($first->kind !== $second->kind || $first->isNative() && $second->isNative() || $first->variantOf === $second->id() || $second->variantOf === $first->id()) {
                    continue;
                }
                $differs = array_keys(array_filter($first->values, fn (TypedValue $v, int $d) => ! $v->equals($second->values[$d]), ARRAY_FILTER_USE_BOTH));
                if (count($differs) === 1) {
                    $d = $differs[0];
                    $found[] = new Divergence($d, [$first->id(), $second->id()], sprintf(
                        '%s (%s) and %s (%s) are the same in every other contract, but not in this one.',
                        $first->mapped->label ?? $first->id(), $first->mapped->field->values[$d],
                        $second->mapped->label ?? $second->id(), $second->mapped->field->values[$d],
                    ), 'check');
                }
            }
        }

        return $found;
    }

    /** "… Dollars" then "(" then the figures, in the first document. */
    private function isWordsThenFigures(FieldOccurrence $words, FieldOccurrence $figures): bool
    {
        $w = $words->locations[0];
        $f = $figures->locations[0];

        return $f->start > $w->end && $f->start - $w->end <= 3 && $this->moneyIn($w->text, words: true) && $this->moneyIn($f->text, words: false);
    }

    private function moneyIn(string $text, bool $words): ?TypedValue
    {
        $detected = $this->detector->detect([$text]);
        if (! $detected || $detected['format']->kind() !== ValueKind::Money) {
            return null;
        }
        $isWords = $detected['format'] instanceof MoneyWordsFormat;

        return $isWords === $words ? $detected['values'][0] : null;
    }
}
