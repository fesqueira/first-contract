<?php

namespace App\Services\Formats;

enum ValueKind: string
{
    case Text = 'text';
    case Date = 'date';
    case Money = 'money';
    case Percent = 'percent';

    /** The catalog type that holds this kind natively (a date code for a date), if any. */
    public function catalogType(): ?string
    {
        return match ($this) {
            self::Date => 'date',
            self::Money => 'currency',
            self::Percent => 'percent',
            self::Text => null,
        };
    }
}
