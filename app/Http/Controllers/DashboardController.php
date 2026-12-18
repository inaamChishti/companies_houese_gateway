<?php

namespace App\Http\Controllers;

use App\Models\FilingDraft;
use App\Models\FilingSubmission;
use App\Services\FilingReadinessService;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $drafts = FilingDraft::query()
            ->where('organization_id', auth()->user()->organization_id)
            ->withCount('submissions')
            ->latest()
            ->get();

        $draftIds = $drafts->modelKeys();
        $submissions = FilingSubmission::query()->whereIn('filing_draft_id', $draftIds);

        $upcomingDeadlines = $drafts
            ->filter(fn (FilingDraft $draft) => $draft->period_end !== null)
            ->map(function (FilingDraft $draft) {
                $dueDate = Carbon::parse($draft->period_end)->addMonthsNoOverflow(9);

                return [
                    'draft' => $draft,
                    'due_date' => $dueDate,
                    'days_remaining' => now()->startOfDay()->diffInDays($dueDate, false),
                ];
            })
            ->filter(fn (array $item) => $item['days_remaining'] >= 0 && $item['days_remaining'] <= 120)
            ->sortBy('due_date')
            ->values();

        return view('dashboard', [
            'totalDrafts' => $drafts->count(),
            'readyDrafts' => $drafts->filter(fn (FilingDraft $draft) => app(FilingReadinessService::class)->check($draft) === [])->count(),
            'rejectedCount' => (clone $submissions)->where('status', 'rejected')->count(),
            'unknownCount' => (clone $submissions)->where('status', 'unknown')->count(),
            'upcomingDeadlines' => $upcomingDeadlines,
            'latestDrafts' => $drafts->take(5),
        ]);
    }
}
