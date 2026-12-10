<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/** PATCH /templates/{id}: gives a template another name. */
final class RenameTemplate extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates): array
    {
        $name = trim((string) $request->validate(['name' => ['required', 'string', 'max:120']])['name']);
        $data = $templates->raw($id) ?? abort(404);
        $templates->save([...$data, 'name' => $name, 'updated_at' => now()->toIso8601String()]);

        return $templates->raw($id);
    }
}
