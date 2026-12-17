<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\FilingDraftChange;
use App\Models\User;
use App\Services\AccountsCsvImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilingDraftEditorTest extends TestCase
{
    use RefreshDatabase;

    private function makeDraft(User $owner): FilingDraft
    {
        $path = base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv');
        $parsed = app(AccountsCsvImportService::class)->parse($path);

        return FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'company_status' => 'active',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'imported_figures' => $parsed['figures'],
            'calculated_figures' => $parsed['calculated'],
            'validation_errors' => $parsed['errors'],
            'status' => 'draft',
        ]);
    }

    public function test_owner_can_edit_draft_and_append_before_after_history(): void
    {
        $owner = User::factory()->create();
        $draft = $this->makeDraft($owner);
        $figures = $draft->imported_figures;
        $figures['staff_costs']['current_year'] = 39900;

        $this->actingAs($owner)
            ->put(route('filings.update', $draft), [
                'company_name' => 'Example Trading Limited',
                'company_status' => 'active',
                'period_start' => '2025-12-01',
                'period_end' => '2026-11-30',
                'figures' => $figures,
            ])
            ->assertRedirect(route('filings.show', $draft));

        $draft->refresh();
        $this->assertSame('Example Trading Limited', $draft->company_name);
        $this->assertSame(4100, $draft->calculated_figures['current_year']['profit_loss']);
        $this->assertSame('draft', $draft->status);

        $change = FilingDraftChange::where('filing_draft_id', $draft->id)->firstOrFail();
        $this->assertSame('Example Trading Ltd', $change->before_data['company_name']);
        $this->assertSame('Example Trading Limited', $change->after_data['company_name']);
        $this->assertSame(40000, $change->before_data['imported_figures']['staff_costs']['current_year']);
        $this->assertSame(39900, $change->after_data['imported_figures']['staff_costs']['current_year']);
    }

    public function test_another_user_cannot_view_or_edit_someone_elses_draft(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $draft = $this->makeDraft($owner);

        $this->actingAs($otherUser)
            ->get(route('filings.edit', $draft))
            ->assertNotFound();

        $this->put(route('filings.update', $draft), [])
            ->assertNotFound();

        $this->assertDatabaseCount('filing_draft_changes', 0);
    }

    public function test_edit_with_missing_comparative_value_is_saved_as_validation_error_not_zero(): void
    {
        $owner = User::factory()->create();
        $draft = $this->makeDraft($owner);
        $figures = $draft->imported_figures;
        $figures['staff_costs']['previous_year'] = '';

        $this->actingAs($owner)
            ->put(route('filings.update', $draft), [
                'company_name' => $draft->company_name,
                'company_status' => $draft->company_status,
                'period_start' => '2025-12-01',
                'period_end' => '2026-11-30',
                'figures' => $figures,
            ])
            ->assertRedirect(route('filings.show', $draft));

        $draft->refresh();
        $this->assertSame('import_errors', $draft->status);
        $this->assertNull($draft->imported_figures['staff_costs']['previous_year']);
        $this->assertStringContainsString('missing previous_year', implode(' ', $draft->validation_errors));
    }
}
