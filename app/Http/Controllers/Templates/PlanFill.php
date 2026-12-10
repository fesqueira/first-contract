<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\FillPlanBuilder;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /templates/{id}/fill: the edits that turn the reference contract into this job's contract. */
final class PlanFill extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates, FillPlanBuilder $builder): JsonResponse
    {
        $data = $request->validate([
            'values' => ['present', 'array'], 'values.*' => ['nullable', 'string', 'max:10000'],
            'wording' => ['sometimes', 'array'], 'wording.*' => ['integer', 'min:0'],
        ]);
        $plan = $builder->build($templates->find($id) ?? abort(404), $data['values'], $data['wording'] ?? []);

        return response()->json($plan, $plan['problems'] === [] ? 200 : 422);
    }
}
