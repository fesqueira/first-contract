<?php

namespace App\Services\Docx\Data;

final readonly class TableCellLocation
{
    public function __construct(
        /** Position of the table among all tables of the story, in document order, from 0. */
        public int $table,
        public int $row,
        /** Position of the cell in its row (merged cells count once). */
        public int $cell,
        /** 1 for a top-level table, 2 for a table inside a cell, and so on. */
        public int $depth,
    ) {}
}
