<?php

namespace App\Services\Revision;

use App\Services\Wording\WordingDifference;

/** A clause by name, as the screens show it: "GOVERNING LAW" + "8.1 This…" → "Governing law · 8.1". */
final class ClauseTitle
{
    public function of(WordingDifference $difference): string
    {
        $name = match ($difference->story->value) {
            'header' => 'Page header',
            'footer' => 'Page footer',
            default => 'Opening of the contract',
        };
        if ($difference->heading) {
            $text = preg_replace('/^ARTICLE\s+\d+\.?\s*/i', '', $difference->heading);
            $name = mb_strtoupper(mb_substr($text, 0, 1)).mb_strtolower(mb_substr($text, 1));
        }
        foreach ($difference->variants as $variant) {
            if ($variant?->text !== null && preg_match('/^(\d+(?:\.\d+)+)\s/', $variant->text, $m)) {
                return "{$name} · {$m[1]}";
            }
        }

        return $name;
    }
}
