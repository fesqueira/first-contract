<?php

namespace App\Services\Mapping;

/**
 * Everything the mapper looks at, collected from the alignment and the detected fields.
 */
final readonly class MappingRequest
{
    /**
     * @param  list<FieldCandidate>  $fields  values that change between files
     * @param  list<RowText>  $rows  rows where constant values may sit (identical rows and the constant parts of rows with fields)
     * @param  list<ProseCandidate>  $prose  rows whose wording differs
     * @param  list<ConstantCandidate>  $labelled  labelled values in identical rows, for the rule-based fallback
     */
    public function __construct(
        public array $fields,
        public array $rows,
        public array $prose,
        public array $labelled,
    ) {}
}
