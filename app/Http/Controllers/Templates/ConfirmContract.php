<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Ready\PreparedContracts;

/**
 * POST /ready/{token}/confirm: Renee compared the checked contract with the earlier ones and confirms it.
 * Only a confirmed contract can be downloaded or sent. Changing a value makes a new file, with a new
 * token, that has to be confirmed again.
 */
final class ConfirmContract extends Controller
{
    public function __invoke(string $token, PreparedContracts $prepared): array
    {
        $about = $prepared->about($token) ?? abort(404);
        abort_unless($about['ready'], 409, 'This contract has not passed every check: it cannot be confirmed.');

        return ['confirmed_at' => $prepared->confirm($token)];
    }
}
