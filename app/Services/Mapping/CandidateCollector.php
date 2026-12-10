<?php

namespace App\Services\Mapping;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Alignment\HeadingDetector;
use App\Services\Docx\Fields\FieldSet;
use App\Services\Docx\Fields\LabelTrimmer;

/**
 * Collects what the mapper looks at: each detected field with its contexts, the rows where
 * constant values may sit, the rows whose wording differs, and labelled values in identical rows.
 */
final class CandidateCollector
{
    /** A labelled constant longer than this is a sentence, not a value. */
    private const MAX_CONSTANT_WORDS = 12;

    public function __construct(private readonly LabelTrimmer $labels = new LabelTrimmer) {}

    public function collect(Alignment $alignment, FieldSet $fields): MappingRequest
    {
        $context = new ContextBuilder($alignment, $fields);

        $candidates = array_map(fn ($field) => new FieldCandidate($field, array_map(
            fn ($o) => $context->at($o->row, $o->locations[0]->start, $o->locations[0]->end),
            $field->occurrences,
        )), $fields->fields);

        $rows = $prose = $labelled = [];
        foreach ($alignment->rows as $i => $row) {
            $first = $row->paragraphs[0];
            if ($first === null || trim($first->text) === '' || HeadingDetector::title($first) !== null) {
                continue;
            }
            if ($row->status === AlignmentStatus::Identical || $row->status === AlignmentStatus::ValuesDiffer) {
                $rows[] = new RowText($i, $row->heading, $context->marked($i, $fields), $context->tablePosition($i));
            }
            if ($row->status === AlignmentStatus::WordingDiffers) {
                $prose[] = new ProseCandidate($i, $row->heading, $row->texts(), $context->at($i, 0, mb_strlen($first->text)));
            }
            if ($row->status === AlignmentStatus::Identical) {
                $start = $this->labels->valueStarts([trim($first->text)])[0];
                $leading = mb_strlen($first->text) - mb_strlen(ltrim($first->text));
                $value = trim(mb_substr(trim($first->text), $start));
                $words = count(preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY));
                if ($value !== '' && $words <= self::MAX_CONSTANT_WORDS) {
                    $offset = $leading + $start;
                    $labelled[] = new ConstantCandidate($i, $context->at($i, $offset, $offset + mb_strlen($value)));
                }
            }
        }

        return new MappingRequest($candidates, $rows, $prose, $labelled);
    }
}
