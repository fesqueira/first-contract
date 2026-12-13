<?php

namespace App\Services\Templates;

use App\Services\Deviations\Deviation;
use App\Services\Formats\Divergence;
use App\Services\Formats\FormattedSet;
use App\Services\Formats\TypedValue;
use App\Services\Wording\WordingDifference;

/**
 * A named template as saved (T19): everything needed to make new contracts from it, without the
 * original analysis. One JSON file under storage/app, next to copies of the uploaded files.
 */
final readonly class StoredTemplate
{
    /**
     * @param  list<array{name: string, file: string, date: ?string, added_at?: string, token?: string}>  $documents
     * @param  list<string>  $notes  how the fields were mapped
     * @param  list<OddFile>  $oddFiles
     * @param  list<Divergence>  $divergences
     * @param  list<Deviation>  $deviations
     * @param  list<WordingDifference>  $wording
     * @param  list<array{part: string, paragraph: int, text: string}>  $text  the base contract with fields as {{F1}}
     * @param  array<string, TypedValue>  $decisions  values decided for deviations, by field id
     * @param  array<int, int>  $wordingChoices  chosen variant, by row
     * @param  list<int>  $counselFlags  rows flagged for counsel
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $createdAt,
        public string $updatedAt,
        public array $documents,
        public int $base,
        public ?string $recencySource,
        public string $mappingSource,
        public array $notes,
        public FormattedSet $fields,
        public array $oddFiles,
        public array $divergences,
        public array $deviations,
        public array $wording,
        public array $text,
        public array $decisions = [],
        public array $wordingChoices = [],
        public array $counselFlags = [],
    ) {}
}
