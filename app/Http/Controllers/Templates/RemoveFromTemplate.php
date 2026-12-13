<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateRepository;
use App\Services\Templates\TemplateSamples;
use App\Services\Templates\TemplateUpdateRefused;

/** DELETE /templates/{id}/files/{document}: takes out a contract that was added after the template was created. */
final class RemoveFromTemplate extends Controller
{
    public function __invoke(string $id, int $document, TemplateRepository $templates, TemplateSamples $samples): array
    {
        $template = $templates->find($id) ?? abort(404);
        abort_unless(isset($template->documents[$document]), 404);

        try {
            $samples->remove($template, $document);
        } catch (TemplateUpdateRefused $e) {
            abort(409, $e->getMessage());
        }

        return $templates->raw($id);
    }
}
