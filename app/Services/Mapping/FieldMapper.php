<?php

namespace App\Services\Mapping;

use App\Services\Docx\Alignment\Alignment;
use App\Services\Docx\Data\DocxDocument;
use App\Services\Docx\Fields\FieldSet;

/**
 * T13: gives each detected field its catalog code, finds the constant values and the scope
 * description. The AI suggests when a key is set; otherwise, or when the AI fails, the rules
 * of the analysis conditions do. Either way every suggestion is verified by code.
 */
final class FieldMapper
{
    public function __construct(
        private readonly AiMapper $ai,
        private readonly RuleMapper $rules,
        private readonly SuggestionVerifier $verifier,
        private readonly CandidateCollector $collector = new CandidateCollector,
    ) {}

    /**
     * @param  list<DocxDocument>  $documents  the documents the alignment was made from
     */
    public function map(Alignment $alignment, FieldSet $fields, array $documents, bool $useAi = true): FieldMapping
    {
        $request = $this->collector->collect($alignment, $fields);

        $note = null;
        $suggestions = null;
        if (! $useAi) {
            $note = 'Matched by the rules of the analysis conditions (AI not used).';
        } elseif (! $this->ai->available()) {
            $note = 'No AI key is set: matched by the rules of the analysis conditions.';
        } else {
            try {
                $suggestions = $this->ai->suggest($request, $alignment->documents);
            } catch (AiUnavailable $e) {
                $note = $e->getMessage().' Matched by the rules of the analysis conditions instead.';
            }
        }
        $suggestions ??= $this->rules->suggest($request);

        $mapping = $this->verifier->verify($suggestions, $alignment, $fields, $documents);

        return $note === null ? $mapping : new FieldMapping($mapping->documents, $mapping->source, $mapping->fields, [$note, ...$mapping->notes]);
    }
}
