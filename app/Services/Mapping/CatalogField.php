<?php

namespace App\Services\Mapping;

/**
 * A merge field the platform already knows (catalog.json).
 */
final readonly class CatalogField
{
    /** The buying company's own details: the same in every contract, inherited. */
    public const COMPANY = 'company';

    /** The subcontractor's details: new for every contract. */
    public const PARTY = 'party';

    /** The project: may be reused from an earlier contract on the same project. */
    public const PROJECT = 'project';

    /** This subcontract's own values (amount, dates, scope): new for every contract. */
    public const JOB = 'job';

    /** A business term (retainage): the company's standard; a person decides when contracts disagree. */
    public const TERM = 'term';

    public function __construct(
        public string $code,
        public string $label,
        /** text, address, date, currency, percent or long_text. */
        public string $type,
        public string $description,
        /** company, party, project, job or term; null when the catalog does not say. */
        public ?string $role = null,
    ) {}

    public function isBuyingCompany(): bool
    {
        return str_starts_with($this->code, 'buying_company_');
    }
}
