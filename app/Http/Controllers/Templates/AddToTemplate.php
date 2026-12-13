<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Ready\PreparedContracts;
use App\Services\Templates\TemplateRepository;
use App\Services\Templates\TemplateSamples;
use App\Services\Templates\TemplateUpdateRefused;

/** POST /ready/{token}/add-to-template: the confirmed contract joins the contracts its template is made from. */
final class AddToTemplate extends Controller
{
    public function __invoke(string $token, PreparedContracts $prepared, TemplateRepository $templates, TemplateSamples $samples): array
    {
        $about = $prepared->about($token) ?? abort(404);
        abort_unless($about['ready'] && isset($about['confirmed_at']), 409, 'Confirm the contract before adding it to the template.');
        $template = $templates->find($about['template']) ?? abort(404);

        try {
            $samples->add($template, $token, $prepared->path($token), $about['name']);
        } catch (TemplateUpdateRefused $e) {
            abort(409, $e->getMessage());
        }

        return $templates->raw($template->id);
    }
}
