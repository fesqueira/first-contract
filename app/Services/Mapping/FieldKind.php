<?php

namespace App\Services\Mapping;

enum FieldKind: string
{
    /** Changes from file to file (found by comparison, T12). */
    case Varies = 'varies';
    /** The same in every file (the buying company's details), found by the mapper. */
    case Constant = 'constant';
    /** A whole paragraph written for each contract (the scope description). */
    case Prose = 'prose';
}
