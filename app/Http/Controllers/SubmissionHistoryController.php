<?php

namespace App\Http\Controllers;

use App\Models\FilingSubmission;

class SubmissionHistoryController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $submissions = FilingSubmission::query()
            ->whereHas('draft', function ($query) use ($user) {
                if (! $user->is_admin) {
                    $query->where('organization_id', $user->organization_id);
                }
                if (! $user->is_admin && ! $user->is_accountant) {
                    $query->where('user_id', $user->id);
                }
            })
            ->with(['draft', 'events.user'])
            ->latest()
            ->paginate(25);

        return view('filings.submissions', compact('submissions'));
    }
}
