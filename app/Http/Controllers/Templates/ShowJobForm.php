<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\JobExtractor;
use App\Services\Job\JobForm;
use App\Services\Templates\TemplateRepository;

/** GET /templates/{id}/form: the fields Renee fills for a new contract from this template. */
final class ShowJobForm extends Controller
{
    public function __invoke(string $id, TemplateRepository $templates, JobForm $form, JobExtractor $extractor): array
    {
        return [...$form->of($templates->find($id) ?? abort(404)), 'can_read_notes' => $extractor->available()];
    }
}
