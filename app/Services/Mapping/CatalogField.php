<?php

namespace App\Services\Mapping;

/**
 * A merge field the platform already knows (catalog.json).
 */
final readonly class CatalogField
{
    public function __construct(
        public string $code,
        public string $label,
        /** text, address, date, currency, percent or long_text. */
        public string $type,
        public string $description,
    ) {}

    public function isBuyingCompany(): bool
    {
        return str_starts_with($this->code, 'buying_company_');
    }
}
