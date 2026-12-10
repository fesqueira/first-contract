<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateStandard;
use Illuminate\Http\Request;

/**
 * POST /templates/{id}/standard: keeps the wording chosen, the clauses flagged for revision and the
 * decisions made, for the next contract. Sent with flags only, it marks clauses as reviewed.
 */
final class SaveStandard extends Controller
{
    public function __invoke(string $id, Request $request, TemplateStandard $standard): array
    {
        $data = $request->validate([
            'wording' => ['sometimes', 'array'], 'wording.*' => ['integer', 'min:0'],
            'flags' => ['sometimes', 'array'], 'flags.*' => ['integer', 'min:0'],
            'decisions' => ['sometimes', 'array'], 'decisions.*' => ['nullable', 'string', 'max:200'],
        ]);

        return $standard->save($id, $data['wording'] ?? null, $request->has('flags') ? ($data['flags'] ?? []) : null, array_filter($data['decisions'] ?? [])) ?? abort(404);
    }
}
