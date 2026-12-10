<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateRepository;

/** GET /templates: the saved templates, newest first. */
final class ListTemplates extends Controller
{
    public function __invoke(TemplateRepository $templates): array
    {
        return $templates->all();
    }
}
