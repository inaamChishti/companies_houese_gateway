<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\FilingSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RejectedFilingCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_fresh_correction_draft_from_a_rejected_submission(): void
    {
        $owner = User::factory()->create();
        $original = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'company_status' => 'active',
            'period_start' => '2025-01-01',
            'period_end' => '2025-12-31',
            'imported_figures' => ['turnover' => ['current_year' => 100, 'previous_year' => 90]],
            'calculated_figures' => ['current_year' => ['profit_loss' => 20]],
            'validation_errors' => [],
            'disclosures' => ['board_approval_date' => '2026-01-10'],
            'accountant_review_status' => 'approved',
            'accountant_review_notes' => 'Reviewed previous version.',
            'director_name' => 'Director Example',
            'director_approval_date' => '2026-01-10',
            'director_approved_at' => now(),
            'director_approved_by' => $owner->id,
            'approved_snapshot' => ['immutable' => true],
            'snapshot_hash' => hash('sha256', 'immutable'),
            'status' => 'submitted',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $original->id,
            'user_id' => $owner->id,
            'mode' => 'simulated',
            'status' => 'rejected',
            'idempotency_key' => hash('sha256', 'correction-rejected'),
            'submission_reference' => 'CORRECTION-REJECTED-1',
            'failure_reason' => 'Example rejection reason',
        ]);

        $this->actingAs($owner)
            ->post(route('filings.corrections.store', [$original, $submission]))
            ->assertRedirect();

        $correction = FilingDraft::where('correction_of_submission_id', $submission->id)->firstOrFail();
        $this->assertSame($owner->id, $correction->user_id);
        $this->assertSame($original->id, $correction->correction_of_draft_id);
        $this->assertSame($original->imported_figures, $correction->imported_figures);
        $this->assertSame('pending', $correction->accountant_review_status);
        $this->assertNull($correction->director_approved_at);
        $this->assertNull($correction->approved_snapshot);
        $this->assertNull($correction->company_auth_code);
        $this->assertDatabaseHas('filing_drafts', ['id' => $original->id, 'snapshot_hash' => $original->snapshot_hash]);
    }

    public function test_user_cannot_create_a_correction_for_another_users_rejected_submission(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'status' => 'draft',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'status' => 'rejected',
            'idempotency_key' => hash('sha256', 'correction-forbidden'),
            'submission_reference' => 'CORRECTION-FORBIDDEN-1',
        ]);

        $this->actingAs($other)
            ->post(route('filings.corrections.store', [$draft, $submission]))
            ->assertNotFound();

        $this->assertDatabaseCount('filing_drafts', 1);
    }
}
