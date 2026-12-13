<?php

namespace App\Services\Templates;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * Saves templates on disk, no database: templates/{id}/template.json and the uploaded files in
 * templates/{id}/sources/.
 */
final class TemplateRepository
{
    public function __construct(
        private readonly Filesystem $disk,
        private readonly TemplateHydrator $hydrator = new TemplateHydrator,
    ) {}

    /** @param  array<string, mixed>  $data  the template as TemplateSerializer writes it */
    public function save(array $data): StoredTemplate
    {
        $this->disk->put($this->path($data['id']), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $this->hydrator->hydrate(json_decode(json_encode($data, JSON_THROW_ON_ERROR), true));
    }

    public function find(string $id): ?StoredTemplate
    {
        $data = $this->raw($id);

        return $data === null ? null : $this->hydrator->hydrate($data);
    }

    /** @return array<string, mixed>|null the template as saved */
    public function raw(string $id): ?array
    {
        if (! preg_match('/^[a-z0-9]{26}$/', $id) || ! $this->disk->exists($this->path($id))) {
            return null;
        }

        return json_decode($this->disk->get($this->path($id)), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array{id: string, name: string, created_at: string, documents: int, fields: int}> newest first */
    public function all(): array
    {
        $templates = [];
        foreach ($this->disk->directories('templates') as $directory) {
            $data = $this->raw(basename($directory));
            if ($data !== null) {
                $templates[] = [
                    'id' => $data['id'],
                    'name' => $data['name'],
                    'created_at' => $data['created_at'],
                    'documents' => count($data['documents']),
                    'fields' => count(array_filter($data['fields'], fn (array $f) => $f['variant_of'] === null)),
                ];
            }
        }
        usort($templates, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at']);

        return $templates;
    }

    /** Copies an uploaded file into the template folder; returns its path relative to that folder. */
    public function storeSource(string $id, int|string $index, string $path, string $name): string
    {
        $file = 'sources/'.$index.'-'.preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($name));
        $this->disk->put('templates/'.$id.'/'.$file, file_get_contents($path));

        return $file;
    }

    public function deleteSource(string $id, string $file): void
    {
        $this->disk->delete('templates/'.$id.'/'.$file);
    }

    public function sourcePath(string $id, string $file): string
    {
        return $this->disk->path('templates/'.$id.'/'.$file);
    }

    public function delete(string $id): void
    {
        if (preg_match('/^[a-z0-9]{26}$/', $id)) {
            $this->disk->deleteDirectory('templates/'.$id);
        }
    }

    private function path(string $id): string
    {
        return 'templates/'.$id.'/template.json';
    }
}
