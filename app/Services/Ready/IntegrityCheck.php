<?php

namespace App\Services\Ready;

/**
 * Priya's guarantee (T32): outside the values, the contract says exactly what the approved text says.
 * Every paragraph of the body, headers and footers is compared with the approved text, word for word;
 * a single changed, missing or extra paragraph fails the check.
 */
final class IntegrityCheck
{
    /** @param  array<string, list<string>>  $expected  from ApprovedText, by part */
    public function check(array $expected, FilledContract $contract): CheckResult
    {
        $problems = [];
        $compared = 0;
        $actual = [];
        foreach ($contract->document->stories as $story) {
            $actual[$story->part] = array_values(array_map(
                fn ($p) => $p->text,
                array_filter($story->paragraphs, fn ($p) => trim($p->text) !== ''),
            ));
        }

        foreach ($expected as $part => $paragraphs) {
            $where = $this->where($part);
            if (! isset($actual[$part])) {
                $problems[] = "The {$where} of the approved contract is missing from this file.";

                continue;
            }
            // The two lists are lined up first, so one missing or extra paragraph is reported once.
            foreach ($this->gaps($paragraphs, $actual[$part], $compared) as [$missing, $found]) {
                $pairs = min(count($missing), count($found));
                for ($i = 0; $i < $pairs; $i++) {
                    $problems[] = "A paragraph of the {$where} differs from the approved text: “{$this->difference($missing[$i], $found[$i])}”.";
                }
                foreach (array_slice($missing, $pairs) as $text) {
                    $problems[] = "The {$where} is missing a paragraph: “{$this->short($text)}”.";
                }
                foreach (array_slice($found, $pairs) as $text) {
                    $problems[] = "The {$where} has a paragraph the approved text does not: “{$this->short($text)}”.";
                }
            }
        }
        foreach (array_diff_key($actual, $expected) as $part => $paragraphs) {
            if ($paragraphs !== []) {
                $problems[] = "This file has a {$this->where($part)} that the approved contract does not.";
            }
        }

        $passed = $problems === [] ? ["All {$compared} paragraphs of the body, header and footer match the approved text word for word, apart from this job's values."] : [];

        return new CheckResult('integrity', 'The legal text is exactly the approved text', $passed, $problems);
    }

    /**
     * The places where the file and the approved text part ways, after lining up the paragraphs they
     * share (longest common subsequence): each gap lists the approved paragraphs not found and the file's
     * paragraphs not approved. $same counts the paragraphs that match.
     *
     * @param  list<string>  $expected
     * @param  list<string>  $actual
     * @return list<array{0: list<string>, 1: list<string>}>
     */
    private function gaps(array $expected, array $actual, int &$same): array
    {
        $n = count($expected);
        $m = count($actual);
        $length = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $length[$i][$j] = $expected[$i] === $actual[$j] ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]);
            }
        }

        $gaps = [];
        $missing = $found = [];
        $i = $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $expected[$i] === $actual[$j]) {
                if ($missing !== [] || $found !== []) {
                    $gaps[] = [$missing, $found];
                    $missing = $found = [];
                }
                $same++;
                $i++;
                $j++;
            } elseif ($j < $m && ($i === $n || $length[$i][$j + 1] >= $length[$i + 1][$j])) {
                $found[] = $actual[$j++];
            } else {
                $missing[] = $expected[$i++];
            }
        }
        if ($missing !== [] || $found !== []) {
            $gaps[] = [$missing, $found];
        }

        return $gaps;
    }

    private function where(string $part): string
    {
        return match (true) {
            str_contains($part, 'header') => 'header',
            str_contains($part, 'footer') => 'footer',
            default => 'body',
        };
    }

    /** Where the two texts start to differ, with a little context. */
    private function difference(string $expected, string $found): string
    {
        $at = 0;
        $max = min(mb_strlen($expected), mb_strlen($found));
        while ($at < $max && mb_substr($expected, $at, 1) === mb_substr($found, $at, 1)) {
            $at++;
        }
        $start = max(0, $at - 30);

        return ($start > 0 ? '…' : '').mb_substr($found, $start, 80).(mb_strlen($found) > $start + 80 ? '…' : '').'” where the approved text says “'.($start > 0 ? '…' : '').mb_substr($expected, $start, 80).(mb_strlen($expected) > $start + 80 ? '…' : '');
    }

    private function short(string $text): string
    {
        return mb_strlen($text) > 80 ? mb_substr($text, 0, 80).'…' : $text;
    }
}
