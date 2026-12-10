<?php

namespace App\Services\Mapping;

/**
 * Checks a cue ("commence the work on {value}", "subcontractor … name {value}") against the
 * words around a value. The words right next to {value} must touch the value, unless a "…"
 * stands between them; parts split by "…" may sit anywhere further away, in order.
 */
final class CueMatcher
{
    /** @return int how many cue words matched (0 when the cue does not match) */
    public function score(string $cue, ValueContext $context): int
    {
        if (! str_contains($cue, '{value}')) {
            return 0;
        }
        [$beforeCue, $afterCue] = explode('{value}', $cue, 2);

        $beforeParts = $this->parts($beforeCue);
        $afterParts = $this->parts($afterCue);
        if ($beforeParts === [] && $afterParts === []) {
            return 0;
        }

        $before = Words::of($context->before);
        $after = Words::of($context->after);

        // A "…" right next to {value} lets the nearest part sit further away too.
        $beforeTouches = ! preg_match('/(…|\.\.\.)\s*$/u', $beforeCue);
        $afterTouches = ! preg_match('/^\s*(…|\.\.\.)/u', $afterCue);

        // Before the value: the last part ends the text, the others come earlier in order.
        $end = count($before);
        foreach (array_reverse($beforeParts) as $i => $part) {
            $end = $i === 0 && $beforeTouches ? ($this->endsWith($before, $part, $end) ? $end - count($part) : -1) : $this->lastBefore($before, $part, $end);
            if ($end < 0) {
                return 0;
            }
        }

        // After the value: the first part starts the text, the others come later in order.
        $start = 0;
        foreach ($afterParts as $i => $part) {
            $start = $i === 0 && $afterTouches ? (array_slice($after, 0, count($part)) === $part ? count($part) : -1) : $this->firstAfter($after, $part, $start);
            if ($start < 0) {
                return 0;
            }
        }

        return array_sum(array_map('count', [...$beforeParts, ...$afterParts]));
    }

    /** @return list<list<string>> */
    private function parts(string $cue): array
    {
        $parts = preg_split('/…|\.\.\./u', $cue);

        return array_values(array_filter(array_map(Words::of(...), $parts), fn (array $words) => $words !== []));
    }

    /** Whether $words[..$end) ends with $part. */
    private function endsWith(array $words, array $part, int $end): bool
    {
        $start = $end - count($part);

        return $start >= 0 && array_slice($words, $start, count($part)) === $part;
    }

    /** Start of the last occurrence of $part ending at or before $end, or -1. */
    private function lastBefore(array $words, array $part, int $end): int
    {
        for ($e = $end; $e >= count($part); $e--) {
            if ($this->endsWith($words, $part, $e)) {
                return $e - count($part);
            }
        }

        return -1;
    }

    /** End of the first occurrence of $part starting at or after $start, or -1. */
    private function firstAfter(array $words, array $part, int $start): int
    {
        for ($s = $start; $s + count($part) <= count($words); $s++) {
            if (array_slice($words, $s, count($part)) === $part) {
                return $s + count($part);
            }
        }

        return -1;
    }
}
