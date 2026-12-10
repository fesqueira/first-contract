<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Response;

/** DELETE /templates/{id}: removes a template and its copies of the files. */
final class DeleteTemplate extends Controller
{
    public function __invoke(string $id, TemplateRepository $templates): Response
    {
        $templates->raw($id) ?? abort(404);
        $templates->delete($id);

        return response()->noContent();
    }
}
