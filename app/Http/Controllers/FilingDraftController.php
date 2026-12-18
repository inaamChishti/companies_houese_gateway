<?php

namespace App\Http\Controllers;

use App\Models\FilingDraft;
use App\Models\FilingDraftChange;
use App\Models\FilingSubmission;
use App\Services\AccountsCsvImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FilingDraftController extends Controller
{
    private function authorizeDraft(FilingDraft $draft): void
    {
        $sameOrganizationAccountant = auth()->user()->is_accountant
            && $draft->organization_id !== null
            && $draft->organization_id === auth()->user()->organization_id;
        abort_unless($draft->user_id === auth()->id() || auth()->user()->is_admin || $sameOrganizationAccountant, 404);
    }

    private function authorizeDraftMutation(FilingDraft $draft): void
    {
        abort_unless($draft->user_id === auth()->id() || auth()->user()->is_admin, 404);
    }

    public function approvalQueue()
    {
        abort_unless(auth()->user()->is_accountant || auth()->user()->is_admin, 403);

        $drafts = FilingDraft::query()
            ->when(! auth()->user()->is_admin, fn ($query) => $query->where('organization_id', auth()->user()->organization_id))
            ->whereNotNull('disclosures')
            ->whereNull('approved_snapshot')
            ->where(function ($query) {
                $query->whereNull('accountant_review_status')->orWhere('accountant_review_status', 'pending');
            })
            ->with('user')
            ->latest()
            ->get();

        return view('filings.approval-queue', compact('drafts'));
    }

    public function createCorrection(FilingDraft $filingDraft, FilingSubmission $submission)
    {
        abort_unless($filingDraft->user_id === auth()->id() || auth()->user()->is_admin, 404);
        abort_unless($submission->filing_draft_id === $filingDraft->id && $submission->status === 'rejected', 404);

        $correction = DB::transaction(function () use ($filingDraft, $submission) {
            $original = FilingDraft::whereKey($filingDraft->id)->lockForUpdate()->firstOrFail();

            return FilingDraft::create([
                'user_id' => $original->user_id,
                'organization_id' => $original->organization_id,
                'correction_of_draft_id' => $original->id,
                'correction_of_submission_id' => $submission->id,
                'company_number' => $original->company_number,
                'company_name' => $original->company_name,
                'company_status' => $original->company_status,
                'period_start' => $original->period_start?->toDateString(),
                'period_end' => $original->period_end?->toDateString(),
                'imported_figures' => $original->imported_figures,
                'calculated_figures' => $original->calculated_figures,
                'validation_errors' => $original->validation_errors,
                'disclosures' => $original->disclosures,
                'source_filename' => $original->source_filename,
                'accountant_review_status' => 'pending',
                'accountant_review_notes' => null,
                'accountant_reviewed_by' => null,
                'accountant_reviewed_at' => null,
                'director_name' => $original->director_name,
                'director_approval_date' => $original->director_approval_date?->toDateString(),
                'director_approved_at' => null,
                'director_approved_by' => null,
                'status' => 'draft',
            ]);
        });

        FilingDraftChange::create([
            'filing_draft_id' => $correction->id,
            'user_id' => auth()->id(),
            'action' => 'created_from_rejected_submission',
            'before_data' => ['source_draft_id' => $filingDraft->id, 'rejected_submission_id' => $submission->id],
            'after_data' => ['correction_draft_id' => $correction->id, 'accountant_review_status' => 'pending'],
        ]);

        return redirect()->route('filings.show', $correction)
            ->with('status', 'Correction draft #'.$correction->id.' created from rejected submission. Previous approvals and generated filing artifacts were not copied; review and approve this new version.');
    }

    public function destroy(FilingDraft $filingDraft)
    {
        $this->authorizeDraftMutation($filingDraft);

        abort_if(
            $filingDraft->approved_snapshot || $filingDraft->snapshots()->exists() || $filingDraft->submissions()->exists(),
            409,
            'This draft cannot be deleted because it has an approved snapshot or submission history.'
        );

        $draftId = $filingDraft->id;
        $filingDraft->delete();

        return redirect()->route('filings.import')->with('status', 'Filing draft #'.$draftId.' deleted successfully.');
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
        $this->authorizeDraftMutation($filingDraft);
        abort_if($filingDraft->approved_snapshot, 409, 'Approved snapshots are immutable. Create a new draft to make changes.');

        return view('filings.edit', ['draft' => $filingDraft, 'fields' => AccountsCsvImportService::FIELDS]);
    }

    public function update(Request $request, FilingDraft $filingDraft, AccountsCsvImportService $importer)
    {
        $this->authorizeDraftMutation($filingDraft);
        abort_if($filingDraft->approved_snapshot, 409, 'Approved snapshots are immutable. Create a new draft to make changes.');

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'min:3', 'max:160'],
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
