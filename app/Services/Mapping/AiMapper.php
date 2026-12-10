<?php

namespace App\Services\Mapping;

/**
 * Asks the AI to map the candidates to catalog codes (retrieval-augmented: the conditions that
 * matter for the candidates are retrieved from the knowledge base and sent with them). General
 * rules, those with no code, are always sent. The answer is only a suggestion: SuggestionVerifier
 * checks it.
 */
final class AiMapper
{
    private const CONDITIONS_PER_CANDIDATE = 3;

    public function __construct(
        private readonly OpenAiClient $client,
        private readonly KnowledgeBase $knowledge,
        private readonly Catalog $catalog,
        private readonly MappingPrompt $prompt = new MappingPrompt,
    ) {}

    public function available(): bool
    {
        return $this->client->configured();
    }

    /**
     * @param  list<string>  $documents
     *
     * @throws AiUnavailable
     */
    public function suggest(MappingRequest $request, array $documents): Suggestions
    {
        $conditions = $this->retrieve($request);
        $answer = $this->client->json(
            $this->prompt->messages($request, $conditions, $this->catalog, $documents),
            'field_mapping',
            $this->prompt->schema($request, $this->catalog),
        );

        return new Suggestions(
            MappingSource::Ai,
            array_values(array_filter(array_map(
                fn ($l) => is_array($l) && is_string($l['field_id'] ?? null) ? new LabelSuggestion($l['field_id'], is_string($l['code'] ?? null) ? $l['code'] : null, (string) ($l['reason'] ?? '')) : null,
                $answer['labels'] ?? [],
            ))),
            array_values(array_filter(array_map(
                fn ($c) => is_array($c) && is_string($c['code'] ?? null) && is_string($c['value'] ?? null) ? new ConstantSuggestion($c['code'], $c['value'], (int) ($c['row'] ?? -1), (string) ($c['reason'] ?? '')) : null,
                $answer['constants'] ?? [],
            ))),
            array_values(array_filter(array_map(
                fn ($p) => is_array($p) && is_int($p['row'] ?? null) ? new ProseSuggestion($p['row'], is_string($p['code'] ?? null) ? $p['code'] : null, (string) ($p['reason'] ?? '')) : null,
                $answer['prose'] ?? [],
            ))),
        );
    }

    /** @return list<Condition> general rules first, then the conditions retrieved for the candidates */
    public function retrieve(MappingRequest $request): array
    {
        $retriever = new ConditionRetriever($this->knowledge);
        $queries = [
            ...array_map(fn (FieldCandidate $c) => implode(' ', $c->field->values).' '.implode(' ', array_map(fn (ValueContext $x) => $x->before.' '.$x->after, $c->contexts)), $request->fields),
            ...array_map(fn (RowText $r) => $r->heading.' '.$r->text, $request->rows),
            ...array_map(fn (ProseCandidate $p) => $p->heading.' '.$p->context->before.' '.implode(' ', $p->texts), $request->prose),
        ];

        $selected = [];
        foreach ($this->knowledge->conditions as $condition) {
            if ($condition->code === null) {
                $selected[$condition->title] = $condition;
            }
        }
        foreach ($queries as $query) {
            foreach ($retriever->retrieve($query, self::CONDITIONS_PER_CANDIDATE) as $condition) {
                $selected[$condition->title] ??= $condition;
            }
        }

        return array_values($selected);
    }
}
