<?php

namespace App\Services\Mapping;

/**
 * What the AI or the rules propose. Nothing here is trusted until SuggestionVerifier has checked it.
 */
final readonly class Suggestions
{
    /**
     * @param  list<LabelSuggestion>  $labels
     * @param  list<ConstantSuggestion>  $constants
     * @param  list<ProseSuggestion>  $prose
     */
    public function __construct(
        public MappingSource $source,
        public array $labels = [],
        public array $constants = [],
        public array $prose = [],
    ) {}

    public function labelFor(string $fieldId): ?LabelSuggestion
    {
        foreach ($this->labels as $label) {
            if ($label->fieldId === $fieldId) {
                return $label;
            }
        }

        return null;
    }
}
