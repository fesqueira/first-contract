<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\ValueCheck;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/** POST /templates/{id}/check: reads the values Renee typed and shows how the contract will write them. */
final class CheckJobValues extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates, ValueCheck $check): array
    {
        $inputs = $request->validate(['values' => ['present', 'array'], 'values.*' => ['nullable', 'string', 'max:10000']])['values'];

        return ['fields' => (object) $check->check($templates->find($id) ?? abort(404), $inputs)['fields']];
    }
}
