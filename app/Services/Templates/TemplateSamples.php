<?php

namespace App\Services\Templates;

use App\Services\Docx\DocxReader;
use App\Services\Mapping\KnownFields;
use App\Services\Mapping\MappingSource;

/**
 * Keeps a template current: adds a contract Renee confirmed to the contracts the template is made from,
 * and takes it out again. The files are analysed again as a whole, so the new contract counts like any
 * other (it becomes the reference when it is the most recent); the field names, the wording chosen, the
 * flags and the decisions are carried over. If a field would be lost or split, nothing is saved.
 */
final class TemplateSamples
{
    public function __construct(
        private readonly DocxReader $reader,
        private readonly ContractAnalyzer $analyzer,
        private readonly TemplateRepository $templates,
        private readonly StandardCarrier $standard = new StandardCarrier,
        private readonly TemplateSerializer $serializer = new TemplateSerializer,
    ) {}

    /**
     * @param  string  $token  names the checked file, so the same contract is never added twice
     *
     * @throws TemplateUpdateRefused
     */
    public function add(StoredTemplate $template, string $token, string $path, string $name): StoredTemplate
    {
        if (in_array($token, array_column($template->documents, 'token'), true)) {
            return $template;
        }
        $file = $this->templates->storeSource($template->id, $token, $path, $name);
        try {
            return $this->rebuild($template, [...$template->documents, ['name' => $name, 'file' => $file, 'added_at' => now()->toIso8601String(), 'token' => $token]]);
        } catch (\Throwable $e) {
            $this->templates->deleteSource($template->id, $file);
            throw $e;
        }
    }

    /**
     * Only a contract added with add() can be removed: the uploaded ones are what the template was made from.
     *
     * @throws TemplateUpdateRefused
     */
    public function remove(StoredTemplate $template, int $document): StoredTemplate
    {
        $removed = $template->documents[$document];
        if (! isset($removed['added_at'])) {
            throw new TemplateUpdateRefused('This contract was uploaded to create the template: it cannot be removed.');
        }
        $saved = $this->rebuild($template, array_diff_key($template->documents, [$document => true]));
        $this->templates->deleteSource($template->id, $removed['file']);

        return $saved;
    }

    /** @param  array<int, array<string, mixed>>  $documents  by their index in the template; a new one comes last */
    private function rebuild(StoredTemplate $template, array $documents): StoredTemplate
    {
        $kept = array_values(array_filter(array_keys($documents), fn (int $d) => isset($template->documents[$d])));
        $known = new KnownFields($template->fields, MappingSource::from($template->mappingSource), array_flip($kept));
        $documents = array_values($documents);

        $read = array_map(fn (array $d) => $this->reader->read($this->templates->sourcePath($template->id, $d['file']), $d['name']), $documents);
        $analysis = $this->analyzer->analyse($read, known: $known);
        $this->refuseLostFields($template, $analysis);

        $now = now()->toIso8601String();
        $data = $this->serializer->fromAnalysis($template->id, $template->name, $analysis, array_column($documents, 'file'), $now);
        $data['created_at'] = $template->createdAt;
        $data['notes'] = $template->notes;
        $data['documents'] = array_map(fn (array $saved, array $d) => [...$saved, ...array_intersect_key($d, ['added_at' => 0, 'token' => 0])], $data['documents'], $documents);

        return $this->templates->save([...$data, ...$this->standard->carry($template, $analysis, $known)]);
    }

    private function refuseLostFields(StoredTemplate $template, TemplateAnalysis $analysis): void
    {
        $codes = function (array $fields): array {
            $codes = array_map(fn ($field) => (string) $field->mapped->code, $fields);
            sort($codes);

            return $codes;
        };
        if ($codes($template->fields->primaries()) !== $codes($analysis->fields->primaries())) {
            throw new TemplateUpdateRefused('The fields of the template would not stay the same with this change, so the template was left as it is.');
        }
        $number = $analysis->fields->forCode('scope_contract_number');
        $numbers = array_map(fn (string $n) => mb_strtolower(trim($n)), $number?->mapped->field->values ?? []);
        if (count($numbers) !== count(array_unique($numbers))) {
            throw new TemplateUpdateRefused('The template already has a contract with this subcontract number.');
        }
    }
}
