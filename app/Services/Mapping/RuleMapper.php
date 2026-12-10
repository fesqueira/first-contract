<?php

namespace App\Services\Mapping;

/**
 * The fallback when there is no AI: matches the cues of the analysis conditions literally.
 *
 * A field takes the code whose cue matches the most words around any of its occurrences,
 * among the codes its values fit (TypeChecker). Values that change never take a buying
 * company code. A tie means no code: a person decides. When two fields want the same
 * code, the better match keeps it. Constants come only from labelled values in identical
 * rows ("Name: Daniel R. Whitaker" under CONTRACTOR).
 */
final class RuleMapper
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly KnowledgeBase $knowledge,
        private readonly CueMatcher $cues = new CueMatcher,
        private readonly TypeChecker $types = new TypeChecker,
    ) {}

    public function suggest(MappingRequest $request): Suggestions
    {
        $labels = [];
        foreach ($request->fields as $candidate) {
            $eligible = array_filter($this->catalog->all(), fn (CatalogField $f) => $f->type !== 'long_text' && ! $f->isBuyingCompany() && $this->types->accepts($f, $candidate->field->values));
            $labels[$candidate->field->id] = $this->best($eligible, $candidate->contexts);
        }
        $labels = $this->keepBestPerCode($labels);

        $used = array_filter(array_map(fn (?array $m) => $m['code'] ?? null, $labels));
        $constants = [];
        foreach ($request->labelled as $candidate) {
            $eligible = array_filter($this->catalog->all(), fn (CatalogField $f) => $f->type !== 'long_text' && ! in_array($f->code, $used, true) && $this->types->accepts($f, [$candidate->context->value]));
            $match = $this->best($eligible, [$candidate->context]);
            if ($match && ($constants[$match['code']]['score'] ?? 0) < $match['score']) {
                $constants[$match['code']] = $match + ['value' => $candidate->context->value, 'row' => $candidate->row];
            }
        }

        $prose = [];
        foreach ($request->prose as $candidate) {
            $match = $this->best(array_filter($this->catalog->all(), fn (CatalogField $f) => $f->type === 'long_text'), [$candidate->context]);
            $prose[] = new ProseSuggestion($candidate->row, $match['code'] ?? null, $match['reason'] ?? 'No cue matched: kept as a wording difference.');
        }

        return new Suggestions(
            MappingSource::Rules,
            array_map(fn (string $id, ?array $m) => new LabelSuggestion($id, $m['code'] ?? null, $m['reason'] ?? 'No cue matched.'), array_keys($labels), $labels),
            array_values(array_map(fn (array $m) => new ConstantSuggestion($m['code'], $m['value'], $m['row'], $m['reason']), $constants)),
            $prose,
        );
    }

    /**
     * @param  array<CatalogField>  $fields
     * @param  list<ValueContext>  $contexts
     * @return array{code: string, score: int, reason: string}|null
     */
    private function best(array $fields, array $contexts): ?array
    {
        $best = null;
        $tie = false;
        foreach ($fields as $field) {
            foreach ($this->knowledge->forCode($field->code) as $condition) {
                foreach ($condition->cues as $cue) {
                    foreach ($contexts as $context) {
                        $score = $this->cues->score($cue, $context);
                        if ($score === 0) {
                            continue;
                        }
                        if ($best === null || $score > $best['score']) {
                            $best = ['code' => $field->code, 'score' => $score, 'reason' => 'Rule: matches “'.$cue.'”.'];
                            $tie = false;
                        } elseif ($score === $best['score'] && $field->code !== $best['code']) {
                            $tie = true;
                        }
                    }
                }
            }
        }

        return $tie ? null : $best;
    }

    /**
     * @param  array<string, array{code: string, score: int, reason: string}|null>  $labels
     * @return array<string, array{code: string, score: int, reason: string}|null>
     */
    private function keepBestPerCode(array $labels): array
    {
        $winner = [];
        foreach ($labels as $id => $match) {
            if ($match && (! isset($winner[$match['code']]) || $labels[$winner[$match['code']]]['score'] < $match['score'])) {
                $winner[$match['code']] = $id;
            }
        }
        foreach ($labels as $id => $match) {
            if ($match && $winner[$match['code']] !== $id) {
                $labels[$id] = null;
            }
        }

        return $labels;
    }
}
