<?php

namespace App\Services\Job;

use App\Services\Docx\Data\StoryType;
use App\Services\Docx\DocxReader;
use App\Services\Docx\ParagraphXml;
use App\Services\Formats\FillPlan;
use App\Services\Formats\FillPlanner;
use App\Services\Mapping\FieldKind;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateRepository;

/**
 * Turns Renee's values into the exact edits the browser makes in the reference contract with SuperDoc
 * (T30): for every place a value is written, the new text in that place's format, the text that must be
 * there now, and where it is (part, paragraph, offsets, header/footer relationship). Clauses whose
 * chosen wording differs from the reference contract are replaced whole. Nothing is planned while a
 * value is missing or cannot be written: the problems say why. A chosen wording can also remove a clause
 * of the reference contract, or add one it lacks, copied with its formatting from a contract that has it.
 */
final class FillPlanBuilder
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly DocxReader $reader,
        private readonly ValueCheck $check = new ValueCheck,
        private readonly FillPlanner $planner = new FillPlanner,
        private readonly ParagraphXml $paragraphXml = new ParagraphXml,
    ) {}

    /**
     * @param  array<string, string|null>  $inputs  what Renee typed, by field id
     * @param  array<int|string, int>  $wordingChoices  chosen variant, by row
     * @return array{edits: list<array<string, mixed>>, problems: list<string>}
     */
    public function build(StoredTemplate $template, array $inputs, array $wordingChoices = []): array
    {
        $base = $template->base;
        ['plan' => $plan, 'problems' => $problems] = $this->places($template, $inputs);
        if ($plan === null) {
            return ['edits' => [], 'problems' => $problems];
        }

        $document = $this->reader->read($this->templates->sourcePath($template->id, $template->documents[$base]['file']), $template->documents[$base]['name']);
        $stories = [];
        foreach ($document->stories as $story) {
            $stories[$story->part] = $story;
        }

        $edits = [];
        foreach ($plan->fills as $fill) {
            $field = $template->fields->field($fill->field);
            if ($field->mapped->kind === FieldKind::Constant) {
                continue;
            }
            $primary = $field->variantOf ? $template->fields->field($field->variantOf) : $field;
            $location = $fill->occurrence->locations[$base];
            $edits[] = [
                'kind' => 'value',
                'field' => $primary->id(),
                'label' => $primary->mapped->label ?? $primary->id(),
                'text' => $fill->text,
                'expected' => $location->text,
                'part' => $location->part,
                'ref' => $stories[$location->part]->relationshipId ?? null,
                'paragraph' => $location->paragraph,
                'start' => $location->start,
                'end' => $location->end,
            ];
        }

        foreach ($template->wording as $difference) {
            $chosen = $wordingChoices[$difference->row] ?? null;
            $current = $this->variantIn($difference, $base);
            if ($chosen === null || $chosen === $current || ! isset($difference->variants[$chosen])) {
                continue;
            }
            $from = $difference->variants[$current]?->text ?? null;
            $to = $difference->variants[$chosen]->text;
            $where = $difference->heading ?? 'the contract';

            if ($from === null && $to !== null) {
                $added = $this->addition($template, $document, $difference, $chosen);
                if (is_string($added)) {
                    $problems[] = $added;
                } else {
                    $edits[] = $added;
                }

                continue;
            }
            $place = $from === null ? null : $this->paragraphWith($document, $from);
            if ($place === null) {
                $problems[] = "A clause in {$where} could not be found in the reference contract.";

                continue;
            }
            $edits[] = $to === null
                ? ['kind' => 'clause_remove', 'field' => null, 'label' => $difference->heading, 'text' => '', 'expected' => $from, ...$place, 'start' => 0, 'end' => mb_strlen($from)]
                : ['kind' => 'clause', 'field' => null, 'label' => $difference->heading, 'text' => $to, 'expected' => $from, ...$place, 'start' => 0, 'end' => mb_strlen($from)];
        }

        return $problems === [] ? ['edits' => $edits, 'problems' => []] : ['edits' => [], 'problems' => $problems];
    }

    /**
     * Every place a value is written in the reference contract, the general contractor's constants
     * included, with the text that goes there. Null with the reasons when a value is missing or cannot
     * be written.
     *
     * @param  array<string, string|null>  $inputs
     * @return array{plan: ?FillPlan, problems: list<string>}
     */
    public function places(StoredTemplate $template, array $inputs): array
    {
        $base = $template->base;
        $checked = $this->check->check($template, $inputs);
        $values = $checked['values'];
        $problems = [];
        foreach ($template->fields->primaries() as $field) {
            if ($field->mapped->kind === FieldKind::Constant) {
                $values[$field->id()] = $field->values[$base];
            } elseif (! isset($values[$field->id()])) {
                $problems[] = ($field->mapped->label ?? $field->id()).': '.($checked['fields'][$field->id()]['problem'] ?? 'Missing.');
            }
        }

        $plan = $this->planner->plan($template->fields, $values);
        $problems = [...$problems, ...array_filter($plan->problems, fn (string $p) => ! str_ends_with($p, 'no value.'))];

        return $problems === [] ? ['plan' => $plan, 'problems' => []] : ['plan' => null, 'problems' => array_values(array_unique($problems))];
    }

    /**
     * A clause the reference contract does not have, copied with its formatting from the most recent
     * contract that has it, to go after the paragraph that precedes it there. A string says why not.
     *
     * @return array<string, mixed>|string
     */
    private function addition(StoredTemplate $template, $document, $difference, int $chosen): array|string
    {
        $where = $difference->heading ?? 'the contract';
        if ($difference->story !== StoryType::Body) {
            return "A clause in the page {$difference->story->value} cannot be added: only clauses of the body can.";
        }
        $after = $difference->anchors[$template->base] ?? null;
        if ($after === null) {
            return "The clause in {$where} cannot be added: this template was saved before clauses could be added. Create the template again from the same files.";
        }

        $text = $difference->variants[$chosen]->text;
        $from = $difference->variants[$chosen]->documents[0];
        $sourcePath = $this->templates->sourcePath($template->id, $template->documents[$from]['file']);
        $source = $this->reader->read($sourcePath, $template->documents[$from]['name']);
        $paragraph = null;
        foreach ($source->body()->paragraphs as $candidate) {
            if ($candidate->text === $text) {
                $paragraph = $candidate;
                break;
            }
        }
        $copy = $paragraph ? $this->paragraphXml->extract($sourcePath, $source->body()->part, $paragraph->nodePath) : null;
        if ($copy === null) {
            return "The clause in {$where} could not be copied from {$template->documents[$from]['name']}.";
        }

        // Placed by the paragraph it follows (or, as the very first clause, before the first paragraph).
        $anchor = $after >= 0 ? $after : 0;
        $anchorText = '';
        foreach ($document->body()->paragraphs as $candidate) {
            if ($candidate->index === $anchor) {
                $anchorText = $candidate->text;
            }
        }

        return [
            'kind' => 'clause_add', 'field' => null, 'label' => $difference->heading, 'text' => $text,
            'expected' => $anchorText, 'part' => $document->body()->part, 'ref' => null, 'paragraph' => $anchor,
            'placement' => $after >= 0 ? 'after' : 'before', 'start' => 0, 'end' => 0,
            'ooxml' => $copy['xml'], 'namespaces' => $copy['namespaces'], 'source' => $template->documents[$from]['name'],
        ];
    }

    private function variantIn($difference, int $document): ?int
    {
        foreach ($difference->variants as $i => $variant) {
            if (in_array($document, $variant->documents, true)) {
                return $i;
            }
        }

        return null;
    }

    /** @return array{part: string, ref: ?string, paragraph: int}|null */
    private function paragraphWith($document, string $text): ?array
    {
        foreach ($document->stories as $story) {
            foreach ($story->paragraphs as $paragraph) {
                if ($paragraph->text === $text) {
                    return ['part' => $story->part, 'ref' => $story->relationshipId, 'paragraph' => $paragraph->index];
                }
            }
        }

        return null;
    }
}
