<?php

namespace App\Services\Templates;

use App\Services\Docx\DocxReader;
use Illuminate\Support\Str;

/**
 * Creates a named template from uploaded files: reads them, analyses them, keeps a copy of each
 * file and saves the template.
 */
final class TemplateCreator
{
    public function __construct(
        private readonly DocxReader $reader,
        private readonly ContractAnalyzer $analyzer,
        private readonly TemplateRepository $repository,
        private readonly TemplateSerializer $serializer = new TemplateSerializer,
    ) {}

    /**
     * @param  list<array{path: string, name: string}>  $files
     * @param  string|null  $name  null to use the name suggested from the contracts
     */
    public function create(?string $name, array $files, bool $useAi = true): StoredTemplate
    {
        $documents = array_map(fn (array $file) => $this->reader->read($file['path'], $file['name']), $files);
        $analysis = $this->analyzer->analyse($documents, $useAi);

        $id = Str::lower((string) Str::ulid());
        $copies = array_map(fn (array $file, int $i) => $this->repository->storeSource($id, $i, $file['path'], $file['name']), $files, array_keys($files));
        $name = trim((string) $name) !== '' ? trim($name) : $analysis->suggestedName();

        return $this->repository->save($this->serializer->fromAnalysis($id, $name, $analysis, $copies, now()->toIso8601String()));
    }
}
