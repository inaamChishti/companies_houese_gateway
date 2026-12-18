<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\FilingSubmission;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_counts_only_the_signed_in_users_filings_and_submission_outcomes(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $otherOrganization = Organization::create(['name' => 'Other Organisation', 'slug' => 'other-org']);
        $other->forceFill(['organization_id' => $otherOrganization->id])->save();

        $ownDraft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Owner Company Ltd',
            'period_start' => now()->subYear()->toDateString(),
            'period_end' => now()->subMonths(6)->toDateString(),
            'imported_figures' => [],
            'status' => 'draft',
        ]);
        $otherDraft = FilingDraft::create([
            'user_id' => $other->id,
            'company_number' => '00000007',
            'company_name' => 'Other Company Ltd',
            'imported_figures' => [],
            'status' => 'draft',
        ]);

        FilingSubmission::create([
            'filing_draft_id' => $ownDraft->id,
            'user_id' => $owner->id,
            'mode' => 'simulated',
            'status' => 'rejected',
            'idempotency_key' => hash('sha256', 'dashboard-own-rejected'),
            'submission_reference' => 'DASH-OWN-REJECTED',
        ]);
        FilingSubmission::create([
            'filing_draft_id' => $ownDraft->id,
            'user_id' => $owner->id,
            'mode' => 'simulated',
            'status' => 'unknown',
            'idempotency_key' => hash('sha256', 'dashboard-own-unknown'),
            'submission_reference' => 'DASH-OWN-UNKNOWN',
        ]);
        FilingSubmission::create([
            'filing_draft_id' => $otherDraft->id,
            'user_id' => $other->id,
            'mode' => 'simulated',
            'status' => 'rejected',
            'idempotency_key' => hash('sha256', 'dashboard-other-rejected'),
            'submission_reference' => 'DASH-OTHER-REJECTED',
        ]);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('totalDrafts', 1)
            ->assertViewHas('rejectedCount', 1)
            ->assertViewHas('unknownCount', 1)
            ->assertSee('Owner Company Ltd')
            ->assertDontSee('Other Company Ltd');
    }
}
