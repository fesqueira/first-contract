<?php

namespace App\Http\Controllers\Revision;

use App\Http\Controllers\Controller;
use App\Services\Revision\ReviewerList;

/** GET /reviewers: the emails registered for revision, kept for every next contract. */
final class ListReviewers extends Controller
{
    public function __invoke(ReviewerList $reviewers): array
    {
        return ['emails' => $reviewers->all()];
    }
}
