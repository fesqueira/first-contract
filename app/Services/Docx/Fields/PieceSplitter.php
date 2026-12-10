<?php

namespace App\Services\Docx\Fields;

use App\Services\Docx\Data\Paragraph;

/**
 * Cuts a paragraph into the pieces a template keeps apart: runs, split again at
 * tabs and line breaks (a header line such as "Contractor⇥⇥Subcontract No. 22"
 * is often one run). Pieces made only of whitespace are dropped.
 */
final class PieceSplitter
{
    /** @return list<TextPiece> */
    public function split(Paragraph $paragraph): array
    {
        $pieces = [];
        foreach ($paragraph->runs as $run) {
            $offset = $run->start;
            foreach (preg_split('/([\t\n])/u', $run->text, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
                $length = mb_strlen($part);
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $start = $offset + mb_strlen($part) - mb_strlen(ltrim($part));
                    $pieces[] = new TextPiece($trimmed, $start, $start + mb_strlen($trimmed));
                }
                $offset += $length;
            }
        }

        return $pieces;
    }
}
