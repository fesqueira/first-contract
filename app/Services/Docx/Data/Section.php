<?php

namespace App\Services\Docx\Data;

final readonly class Section
{
    /**
     * @param  list<HeaderFooterReference>  $headers
     * @param  list<HeaderFooterReference>  $footers
     */
    public function __construct(
        public int $index,
        public bool $differentFirstPage,
        public array $headers,
        public array $footers,
    ) {}
}
