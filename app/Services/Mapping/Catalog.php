<?php

namespace App\Services\Mapping;

/**
 * The merge fields the platform knows, read from catalog.json.
 */
final class Catalog
{
    /** @var array<string, CatalogField> */
    private array $fields = [];

    /** @param  list<CatalogField>  $fields */
    public function __construct(array $fields)
    {
        foreach ($fields as $field) {
            $this->fields[$field->code] = $field;
        }
    }

    public static function fromFile(string $path): self
    {
        $data = json_decode((string) @file_get_contents($path), true);
        if (! is_array($data['merge_fields'] ?? null)) {
            throw new \RuntimeException("The catalog at {$path} cannot be read.");
        }

        return new self(array_map(
            fn (array $f) => new CatalogField($f['code'], $f['label'], $f['type'], $f['description'] ?? '', $f['role'] ?? null),
            $data['merge_fields'],
        ));
    }

    public function get(string $code): ?CatalogField
    {
        return $this->fields[$code] ?? null;
    }

    /** @return list<CatalogField> */
    public function all(): array
    {
        return array_values($this->fields);
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_keys($this->fields);
    }
}
