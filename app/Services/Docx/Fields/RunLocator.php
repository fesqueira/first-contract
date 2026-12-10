<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Data\Paragraph;

/**
 * Says which runs of a paragraph hold a span of its text.
 */
final class RunLocator
{
    /**
     * @return array{runs: list<int>, wholeRuns: bool} indexes of the runs the span touches, and whether it covers
     *                                                 exactly those runs (so the value can be replaced run by run)
     */
    public function locate(Paragraph $paragraph, int $start, int $end): array
    {
        $runs = [];
        foreach ($paragraph->runs as $run) {
            if ($run->start < $end && $run->end > $start) {
                $runs[] = $run;
            }
        }

        $whole = $runs !== [] && $runs[0]->start === $start && end($runs)->end === $end;

        return ['runs' => array_map(fn ($run) => $run->index, $runs), 'wholeRuns' => $whole];
    }
}
