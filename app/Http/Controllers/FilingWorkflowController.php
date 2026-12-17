<?php

namespace App\Http\Controllers;

use App\Models\FilingDraft;
use App\Models\FilingDraftChange;
use App\Models\FilingSubmission;
use App\Models\TaxonomyMapping;
use App\Models\User;
use App\Services\AccountsPackageService;
use App\Services\ArelleValidationService;
use App\Services\FilingReadinessService;
use App\Services\FilingSnapshotService;
use App\Services\IxbrlGenerationService;
use App\Services\SimulatedGatewayService;
use App\Services\TaxonomyMappingService;
use Illuminate\Http\Request;
use RuntimeException;

class FilingWorkflowController extends Controller
{
    private function authorizeDraft(FilingDraft $draft): void
    {
        abort_unless($draft->user_id === auth()->id() || auth()->user()->is_admin, 404);
    }

    private function adminOnly(): void
    {
        abort_unless(auth()->user()->is_admin, 403);
    }

    private function accountantOnly(): void
    {
        abort_unless(auth()->user()->is_accountant, 403, 'Only a user explicitly assigned the accountant reviewer permission can record accountant approval.');
    }

    public function disclosures(FilingDraft $filingDraft)
    {
        $this->authorizeDraft($filingDraft);

        return view('filings.disclosures', ['draft' => $filingDraft]);
    }

    public function saveDisclosures(Request $request, FilingDraft $filingDraft)
    {
        $this->authorizeDraft($filingDraft);
        abort_if($filingDraft->approved_snapshot, 409, 'Approved snapshots are locked. Create a new draft for amendments.');
        $validated = $request->validate([
            'previous_company_name' => ['nullable', 'string', 'max:255'],
            'jurisdiction' => ['required', 'in:England and Wales'],
            'legal_form' => ['required', 'in:Private limited by shares'],
            'company_auth_code' => ['nullable', 'regex:/^[A-Za-z0-9]{6,8}$/'],
            'trading_confirmed' => ['required', 'in:yes,no'],
            'excluded_entities_confirmed' => ['required', 'in:yes,no'],
            'comparative_period_start' => ['required', 'date'],
            'comparative_period_end' => ['required', 'date', 'after_or_equal:comparative_period_start'],
            'currency' => ['required', 'in:GBP'],
            'rounding' => ['required', 'in:nearest_pound'],
            'micro_eligibility_evidence' => ['required', 'string', 'max:5000'],
            'audit_exemption_basis' => ['required', 'string', 'max:5000'],
            'members_s476' => ['required', 'in:yes,no'],
            'directors_responsibilities' => ['required', 'in:yes,no'],
            'frs105_basis' => ['required', 'string', 'max:5000'],
            'employees_confirmed' => ['required', 'in:yes,no'],
            'off_balance_sheet' => ['required', 'string', 'max:5000'],
            'director_advances' => ['required', 'string', 'max:5000'],
            'director_guarantees' => ['required', 'string', 'max:5000'],
            'commitments_contingencies' => ['required', 'string', 'max:5000'],
            'pension_group_commitments' => ['required', 'string', 'max:5000'],
            'security' => ['required', 'string', 'max:5000'],
            'going_concern_restating_matters' => ['required', 'string', 'max:5000'],
            'filing_copy_basis' => ['required', 'in:full,permitted_abridged'],
            'board_approval_date' => ['required', 'date'],
            'signing_director' => ['required', 'string', 'max:255'],
            'authorised_filer' => ['required', 'string', 'max:255'],
            'submission_permission' => ['required', 'in:yes,no'],
        ]);
        $before = $filingDraft->disclosures;
        $companyAuthCode = $validated['company_auth_code'] ?? null;
        unset($validated['company_auth_code']);
        $changes = [
            'accountant_review_status' => 'pending',
            'accountant_review_notes' => null,
            'accountant_reviewed_by' => null,
            'accountant_reviewed_at' => null,
            'disclosures' => $validated,
            'director_name' => $validated['signing_director'],
            'director_approval_date' => $validated['board_approval_date'],
            'director_approved_at' => null,
            'director_approved_by' => null,
            'status' => 'draft',
        ];
        if (filled($companyAuthCode)) {
            $changes['company_auth_code'] = $companyAuthCode;
        }
        $filingDraft->forceFill($changes)->save();
        FilingDraftChange::create([
            'filing_draft_id' => $filingDraft->id, 'user_id' => auth()->id(),
            'action' => 'disclosures_updated', 'before_data' => ['disclosures' => $before],
            'after_data' => ['disclosures' => $validated],
        ]);

        return redirect()->route('filings.disclosures', $filingDraft)->with('status', 'Disclosure responses saved. Awaiting accountant review and director approval.');
    }

    public function accountantReview(Request $request, FilingDraft $filingDraft)
    {
        $this->accountantOnly();
        abort_if($filingDraft->approved_snapshot, 409, 'Snapshot is locked.');
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,changes_required'],
            'notes' => ['required', 'string', 'min:10', 'max:5000'],
        ]);
        $filingDraft->forceFill([
            'accountant_review_status' => $validated['decision'],
            'accountant_review_notes' => $validated['notes'] ?? null,
            'accountant_reviewed_by' => auth()->id(),
            'accountant_reviewed_at' => now(),
            'director_approved_at' => null,
            'director_approved_by' => null,
            'status' => 'draft',
        ])->save();
        FilingDraftChange::create([
            'filing_draft_id' => $filingDraft->id, 'user_id' => auth()->id(),
            'action' => 'accountant_review_'.$validated['decision'],
            'before_data' => [], 'after_data' => ['decision' => $validated['decision'], 'notes' => $validated['notes'] ?? null],
        ]);

        return back()->with('status', 'Accountant review decision recorded.');
    }

    public function directorApprove(Request $request, FilingDraft $filingDraft, FilingReadinessService $readiness)
    {
        $this->authorizeDraft($filingDraft);
        abort_if($filingDraft->approved_snapshot, 409, 'Snapshot already locked.');
        $request->validate(['confirm' => ['required', 'accepted'], 'director_name_confirmation' => ['required', 'string', 'max:255']]);
        $expected = trim((string) $filingDraft->director_name);
        $provided = trim((string) $request->input('director_name_confirmation'));
        abort_unless($expected !== '' && mb_strtolower($expected) === mb_strtolower($provided) && mb_strtolower($expected) === mb_strtolower(auth()->user()->name), 422, 'The signed-in account name and confirmation must match the named signing director.');
        $issues = $readiness->check($filingDraft);
        if ($issues) {
            return back()->withErrors($issues)->withInput();
        }
        $filingDraft->forceFill([
            'director_approved_at' => now(), 'director_approved_by' => auth()->id(), 'status' => 'director_approved',
        ])->save();
        FilingDraftChange::create([
            'filing_draft_id' => $filingDraft->id, 'user_id' => auth()->id(), 'action' => 'director_approved',
            'before_data' => ['status' => 'draft'], 'after_data' => ['status' => 'director_approved', 'approved_at' => now()->toISOString()],
        ]);

        return back()->with('status', 'Director approval recorded. Snapshot creation is now available.');
    }

    public function snapshot(FilingDraft $filingDraft, FilingSnapshotService $service)
    {
        $this->authorizeDraft($filingDraft);
        try {
            $result = $service->create($filingDraft);
        } catch (RuntimeException $exception) {
            return back()->withErrors([$exception->getMessage()]);
        }

        return back()->with('status', 'Approved snapshot v'.$result['version'].' created. SHA-256: '.$result['hash']);
    }

    public function generate(FilingDraft $filingDraft, IxbrlGenerationService $service)
    {
        $this->authorizeDraft($filingDraft);
        try {
            $path = $service->generate($filingDraft);
        } catch (RuntimeException $exception) {
            return back()->withErrors([$exception->getMessage()]);
        }

        return back()->with('status', 'iXBRL draft generated: '.$path.'. Run Arelle validation before packaging.');
    }

    public function validateIxbrl(FilingDraft $filingDraft, ArelleValidationService $service)
    {
        $this->authorizeDraft($filingDraft);
        $result = $service->validate($filingDraft);

        return $result['passed'] ? back()->with('status', 'Arelle validation passed.') : back()->withErrors($result['errors']);
    }

    public function package(FilingDraft $filingDraft, AccountsPackageService $service)
    {
        $this->authorizeDraft($filingDraft);
        try {
            $path = $service->build($filingDraft);
        } catch (RuntimeException $exception) {
            return back()->withErrors([$exception->getMessage()]);
        }

        return back()->with('status', 'Test-mode GovTalk XML envelope prepared and FormSubmission XSD-validated: '.$path.'. It has not been transmitted to Companies House.');
    }

    public function taxonomy()
    {
        abort_unless(auth()->user()->is_admin || auth()->user()->is_accountant, 403);

        return view('admin.taxonomy', [
            'mappings' => TaxonomyMapping::orderBy('field_code')->get(),
            'readiness' => app(TaxonomyMappingService::class)->readiness(),
        ]);
    }

    public function updateTaxonomy(Request $request, TaxonomyMapping $mapping)
    {
        $data = $request->validate([
            'qname' => ['nullable', 'string', 'max:255'],
            'namespace' => ['nullable', 'url', 'max:1000'],
            'dimensions' => ['nullable', 'string', 'max:2000'],
            'taxonomy_version' => ['nullable', 'string', 'max:100'],
            'sign_rule' => ['nullable', 'in:positive,negative,as_reported'],
            'status' => ['required', 'in:PENDING,APPROVED,REJECTED'],
        ]);
        if ($data['status'] === 'APPROVED') {
            $this->accountantOnly();
        } else {
            $this->adminOnly();
        }
        $dimensions = null;
        if (filled($data['dimensions'] ?? null)) {
            $dimensions = json_decode($data['dimensions'], true);
            if (! is_array($dimensions)) {
                return back()->withErrors(['dimensions' => 'Dimensions must be valid JSON.']);
            }
        }
        if ($data['status'] === 'APPROVED' && (! filled($data['qname']) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*:[A-Za-z_][A-Za-z0-9_.-]*$/', $data['qname']) || ! filled($data['namespace']) || ! filled($data['taxonomy_version']) || ! filled($data['sign_rule']))) {
            return back()->withErrors(['status' => 'A valid prefixed QName, namespace, taxonomy version and sign rule are required before approval.']);
        }
        $mapping->forceFill([
            'qname' => $data['qname'], 'namespace' => $data['namespace'], 'dimensions' => $dimensions,
            'taxonomy_version' => $data['taxonomy_version'], 'sign_rule' => $data['sign_rule'] ?? null, 'status' => $data['status'],
            'verified_by' => auth()->user()->email, 'verified_at' => $data['status'] === 'APPROVED' ? now() : null,
        ])->save();

        return back()->with('status', 'Taxonomy mapping saved.');
    }

    public function submitSimulated(FilingDraft $filingDraft, SimulatedGatewayService $gateway)
    {
        $this->authorizeDraft($filingDraft);
        try {
            $submission = $gateway->submit($filingDraft, auth()->user());
        } catch (RuntimeException $exception) {
            return back()->withErrors([$exception->getMessage()]);
        }

        return back()->with('status', 'SIMULATED submission '.$submission->submission_reference.' created. No Companies House request was sent.');
    }

    public function pollSimulated(FilingDraft $filingDraft, FilingSubmission $submission, SimulatedGatewayService $gateway)
    {
        $this->authorizeDraft($filingDraft);
        abort_unless($submission->filing_draft_id === $filingDraft->id && $submission->mode === 'simulated', 404);
        $gateway->poll($submission, auth()->user());

        return back()->with('status', 'Simulated submission status refreshed.');
    }

    public function reviewers()
    {
        $this->adminOnly();

        return view('admin.reviewers', ['users' => User::orderBy('name')->get()]);
    }

    public function accountantReviewers()
    {
        $this->adminOnly();

        return view('admin.accountant-reviewers', ['users' => User::orderBy('name')->get()]);
    }

    public function setAccountantRole(Request $request, User $user)
    {
        $this->adminOnly();
        $data = $request->validate(['is_accountant' => ['required', 'boolean']]);
        $user->forceFill(['is_accountant' => $data['is_accountant']])->save();

        return back()->with('status', 'Accountant reviewer permission updated for '.$user->email.'. Assign only to the qualified reviewer.');
    }
}
