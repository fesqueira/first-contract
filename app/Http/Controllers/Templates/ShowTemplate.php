<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateRepository;

/** GET /templates/{id}: one template as saved. */
final class ShowTemplate extends Controller
{
    public function __invoke(string $id, TemplateRepository $templates): array
    {
        return $templates->raw($id) ?? abort(404);
    }
}
