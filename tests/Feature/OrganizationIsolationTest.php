<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\FilingSubmission;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_can_only_open_and_review_drafts_in_their_own_organization(): void
    {
        $organizationA = Organization::firstOrCreate(['slug' => 'default'], ['name' => 'Default Organisation']);
        $organizationB = Organization::create(['name' => 'Separate Organisation', 'slug' => 'separate']);

        $accountant = User::factory()->create(['is_accountant' => true]);
        $accountant->forceFill(['organization_id' => $organizationA->id])->save();

        $ownerA = User::factory()->create();
        $ownerA->forceFill(['organization_id' => $organizationA->id])->save();
        $ownerB = User::factory()->create();
        $ownerB->forceFill(['organization_id' => $organizationB->id])->save();

        $draftA = FilingDraft::create([
            'user_id' => $ownerA->id,
            'organization_id' => $organizationA->id,
            'company_number' => '00000006',
            'company_name' => 'Organisation A Ltd',
            'imported_figures' => [],
            'disclosures' => ['jurisdiction' => 'England and Wales'],
            'status' => 'draft',
        ]);
        $draftB = FilingDraft::create([
            'user_id' => $ownerB->id,
            'organization_id' => $organizationB->id,
            'company_number' => '00000007',
            'company_name' => 'Organisation B Ltd',
            'imported_figures' => [],
            'disclosures' => ['jurisdiction' => 'England and Wales'],
            'status' => 'draft',
        ]);

        $this->actingAs($accountant)
            ->get(route('filings.show', $draftA))
            ->assertOk();

        $this->get(route('filings.edit', $draftA))->assertNotFound();
        $this->delete(route('filings.destroy', $draftA))->assertNotFound();
        $this->get(route('filings.show', $draftB))->assertNotFound();

        $this->post(route('filings.accountant-review', $draftB), [
            'decision' => 'approved',
            'notes' => 'This review must not cross organisation boundaries.',
        ])->assertNotFound();

        $this->get(route('approval.index'))
            ->assertOk()
            ->assertSee('Organisation A Ltd')
            ->assertDontSee('Organisation B Ltd');
    }

    public function test_new_users_and_drafts_are_assigned_to_the_default_organization(): void
    {
        $user = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $user->id,
            'company_number' => '00000008',
            'company_name' => 'Default Org Ltd',
            'imported_figures' => [],
            'status' => 'draft',
        ]);

        $this->assertNotNull($user->fresh()->organization_id);
        $this->assertSame($user->fresh()->organization_id, $draft->organization_id);
    }

    public function test_submission_history_is_scoped_to_owner_or_same_organization_reviewer(): void
    {
        $organizationA = Organization::firstOrCreate(['slug' => 'default'], ['name' => 'Default Organisation']);
        $organizationB = Organization::create(['name' => 'Other Organisation', 'slug' => 'other-history']);
        $ownerA = User::factory()->create();
        $ownerA->forceFill(['organization_id' => $organizationA->id])->save();
        $ownerB = User::factory()->create();
        $ownerB->forceFill(['organization_id' => $organizationB->id])->save();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $accountant->forceFill(['organization_id' => $organizationA->id])->save();

        $draftA = FilingDraft::create(['user_id' => $ownerA->id, 'organization_id' => $organizationA->id, 'company_number' => '00000006', 'company_name' => 'Org A Ltd', 'imported_figures' => [], 'status' => 'draft']);
        $draftB = FilingDraft::create(['user_id' => $ownerB->id, 'organization_id' => $organizationB->id, 'company_number' => '00000007', 'company_name' => 'Org B Ltd', 'imported_figures' => [], 'status' => 'draft']);
        FilingSubmission::create(['filing_draft_id' => $draftA->id, 'user_id' => $ownerA->id, 'status' => 'accepted', 'idempotency_key' => hash('sha256', 'org-a-history'), 'submission_reference' => 'ORG-A-HISTORY']);
        FilingSubmission::create(['filing_draft_id' => $draftB->id, 'user_id' => $ownerB->id, 'status' => 'rejected', 'idempotency_key' => hash('sha256', 'org-b-history'), 'submission_reference' => 'ORG-B-HISTORY']);

        $this->actingAs($ownerA)->get(route('filings.submissions.index'))
            ->assertOk()->assertSee('ORG-A-HISTORY')->assertDontSee('ORG-B-HISTORY');

        $this->actingAs($accountant)->get(route('filings.submissions.index'))
            ->assertOk()->assertSee('ORG-A-HISTORY')->assertDontSee('ORG-B-HISTORY');
    }
}
