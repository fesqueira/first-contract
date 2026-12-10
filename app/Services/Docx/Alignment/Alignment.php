<?php

namespace App\Services\Docx\Alignment;

final readonly class Alignment
{
    /**
     * @param  list<string>  $documents  document names, in the order given
     * @param  list<AlignedRow>  $rows  header rows, then body rows, then footer rows
     */
    public function __construct(
        public array $documents,
        public array $rows,
    ) {}

    /** @return list<AlignedRow> */
    public function rowsWith(AlignmentStatus $status): array
    {
        return array_values(array_filter($this->rows, fn (AlignedRow $row) => $row->status === $status));
    }
}
