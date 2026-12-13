<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\DateOrder;
use App\Services\Job\DateOrderMessages;
use App\Services\Job\ValueCheck;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/** POST /templates/{id}/check: reads the values Renee typed, shows how the contract will write them, and compares the dates. */
final class CheckJobValues extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates, ValueCheck $check, DateOrder $dates, DateOrderMessages $messages): array
    {
        $inputs = $request->validate(['values' => ['present', 'array'], 'values.*' => ['nullable', 'string', 'max:10000']])['values'];

        $template = $templates->find($id) ?? abort(404);
        ['fields' => $fields, 'values' => $values] = $check->check($template, $inputs);

        // Dates that contradict each other stop Renee here, on the date to correct. An empty or unreadable date already says so.
        $result = $dates->compare($template, $values, $inputs);
        foreach ($result->conflicts as $conflict) {
            $field = $template->fields->forCode($conflict->date()->value)->id();
            $fields[$field] = ['ok' => false, 'problem' => $messages->conflict($conflict, $result)];
        }

        return ['fields' => (object) $fields];
    }
}
