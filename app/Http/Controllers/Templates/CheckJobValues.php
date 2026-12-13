<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\DateOrder;
use App\Services\Job\ValueCheck;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/** POST /templates/{id}/check: reads the values Renee typed, shows how the contract will write them, and compares the dates. */
final class CheckJobValues extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates, ValueCheck $check, DateOrder $dates): array
    {
        $inputs = $request->validate(['values' => ['present', 'array'], 'values.*' => ['nullable', 'string', 'max:10000']])['values'];

        $template = $templates->find($id) ?? abort(404);
        ['fields' => $fields, 'values' => $values] = $check->check($template, $inputs);

        // Each value can be read on its own; dates that contradict each other still stop Renee here.
        foreach ($dates->problems($template, $values) as $field => $problem) {
            $fields[$field] = ['ok' => false, 'problem' => $problem];
        }

        return ['fields' => (object) $fields];
    }
}
