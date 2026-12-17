<?php

namespace App\Http\Controllers;

use App\Models\FilingDraft;
use App\Models\FilingDraftChange;
use App\Services\AccountsCsvImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FilingDraftController extends Controller
{
    private function authorizeDraft(FilingDraft $draft): void
    {
        abort_unless($draft->user_id === auth()->id() || auth()->user()->is_admin, 404);
    }

    public function show(FilingDraft $filingDraft)
    {
        $this->authorizeDraft($filingDraft);

        return view('filings.show', [
            'draft' => $filingDraft,
            'changes' => $filingDraft->changes()->with('user')->get(),
            'submissions' => $filingDraft->submissions()->with('events')->get(),
            'readinessIssues' => app(\App\Services\FilingReadinessService::class)->check($filingDraft),
            'mappingReadiness' => app(\App\Services\TaxonomyMappingService::class)->readiness(),
            'eligibility' => app(\App\Services\MicroEntityEligibilityService::class)->evaluate($filingDraft),
            'snapshotIntegrity' => $filingDraft->approved_snapshot ? app(\App\Services\FilingSnapshotService::class)->verify($filingDraft) : null,
        ]);
    }

    public function edit(FilingDraft $filingDraft)
    {
        $this->authorizeDraft($filingDraft);
        abort_if($filingDraft->approved_snapshot, 409, 'Approved snapshots are immutable. Create a new draft to make changes.');

        return view('filings.edit', ['draft' => $filingDraft, 'fields' => AccountsCsvImportService::FIELDS]);
    }

    public function update(Request $request, FilingDraft $filingDraft, AccountsCsvImportService $importer)
    {
        $this->authorizeDraft($filingDraft);
        abort_if($filingDraft->approved_snapshot, 409, 'Approved snapshots are immutable. Create a new draft to make changes.');

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'company_status' => ['nullable', 'string', 'max:100'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'figures' => ['required', 'array'],
        ]);

        $figuresInput = $validated['figures'];
        abort_unless(count($figuresInput) === count(AccountsCsvImportService::FIELDS), 422, 'All 17 CSV fields are required.');

        $csvPath = tempnam(sys_get_temp_dir(), 'ch-accounts-');
        try {
            $handle = fopen($csvPath, 'w');
            fputcsv($handle, ['field', 'current_year', 'previous_year']);
            foreach (AccountsCsvImportService::FIELDS as $field) {
                abort_unless(isset($figuresInput[$field]) && is_array($figuresInput[$field]), 422, 'Missing field: '.$field);
                fputcsv($handle, [$field, $figuresInput[$field]['current_year'] ?? '', $figuresInput[$field]['previous_year'] ?? '']);
            }
            fclose($handle);
            $result = $importer->parse($csvPath);
        } finally {
            if (file_exists($csvPath)) {
                @unlink($csvPath);
            }
        }

        DB::transaction(function () use ($filingDraft, $validated, $result) {
            $draft = FilingDraft::whereKey($filingDraft->id)->lockForUpdate()->firstOrFail();
            abort_if($draft->approved_snapshot, 409, 'Approved snapshots are immutable.');
            $before = [
                'company_name' => $draft->company_name, 'company_status' => $draft->company_status,
                'period_start' => $draft->period_start?->toDateString(), 'period_end' => $draft->period_end?->toDateString(),
                'imported_figures' => $draft->imported_figures, 'calculated_figures' => $draft->calculated_figures,
                'validation_errors' => $draft->validation_errors, 'status' => $draft->status,
            ];
            $draft->fill([
                'company_name' => $validated['company_name'], 'company_status' => $validated['company_status'] ?? null,
                'period_start' => $validated['period_start'], 'period_end' => $validated['period_end'],
                'imported_figures' => $result['figures'], 'calculated_figures' => $result['calculated'],
                'validation_errors' => $result['errors'], 'status' => $result['errors'] ? 'import_errors' : 'draft',
                'accountant_review_status' => 'pending', 'accountant_review_notes' => null,
                'accountant_reviewed_by' => null, 'accountant_reviewed_at' => null,
                'director_approved_at' => null, 'director_approved_by' => null,
            ])->save();
            $after = [
                'company_name' => $draft->company_name, 'company_status' => $draft->company_status,
                'period_start' => $draft->period_start?->toDateString(), 'period_end' => $draft->period_end?->toDateString(),
                'imported_figures' => $draft->imported_figures, 'calculated_figures' => $draft->calculated_figures,
                'validation_errors' => $draft->validation_errors, 'status' => $draft->status,
            ];
            FilingDraftChange::create([
                'filing_draft_id' => $draft->id, 'user_id' => auth()->id(), 'action' => 'updated',
                'before_data' => $before, 'after_data' => $after,
            ]);
        });

        return redirect()->route('filings.show', $filingDraft)->with('status', 'Draft updated and preliminary checks rerun. Previous approval has been cleared.');
    }
}
