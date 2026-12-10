<?php

namespace App\Http\Controllers\Revision;

use App\Http\Controllers\Controller;
use App\Services\Revision\ReviewerList;
use Illuminate\Http\Request;

/** POST /reviewers: registers an email for revision, once. */
final class AddReviewer extends Controller
{
    public function __invoke(Request $request, ReviewerList $reviewers): array
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254']], ['email.email' => 'Write an email address, for example legal@northgate.com.']);

        return ['emails' => $reviewers->add($data['email'])];
    }
}
