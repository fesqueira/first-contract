<?php

namespace App\Services\Docx\Alignment;

enum AlignmentStatus: string
{
    /** Same text in every document. */
    case Identical = 'identical';

    /** Only value-like parts differ: names, numbers, dates, amounts. */
    case ValuesDiffer = 'values_differ';

    /** Ordinary words differ: a candidate wording variant for the person to decide. */
    case WordingDiffers = 'wording_differs';

    /** At least one document has no matching paragraph. */
    case OnlyInSome = 'only_in_some';
}
