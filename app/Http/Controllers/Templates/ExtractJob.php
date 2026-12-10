<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\JobExtractor;
use App\Services\Job\JobValue;
use App\Services\Job\NextSubcontractNumber;
use App\Services\Job\ProjectPrefill;
use App\Services\Mapping\AiUnavailable;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/** POST /templates/{id}/extract: reads Renee's notes about the job into the form. */
final class ExtractJob extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates, JobExtractor $extractor, ProjectPrefill $prefill, NextSubcontractNumber $numbering): array
    {
        $notes = $request->validate(['notes' => ['required', 'string', 'max:10000']])['notes'];
        $template = $templates->find($id) ?? abort(404);

        try {
            $values = $numbering->suggest($template, $prefill->fill($template, $extractor->extract($template, $notes)));
        } catch (AiUnavailable) {
            return ['values' => (object) [], 'message' => 'The notes could not be read automatically right now. Type the values in the form below.'];
        }

        return ['values' => (object) array_map(fn (JobValue $v) => $v->toArray(), $values)];
    }
}
