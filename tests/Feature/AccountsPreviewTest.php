<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountsPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_read_only_accounts_preview(): void
    {
        $owner = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '12345678',
            'company_name' => 'Preview Trading Ltd',
            'period_start' => '2025-01-01',
            'period_end' => '2025-12-31',
            'imported_figures' => [
                'turnover' => ['current_year' => 100000, 'previous_year' => 90000],
            ],
            'calculated_figures' => [],
            'disclosures' => [
                'comparative_period_start' => '2024-01-01',
                'comparative_period_end' => '2024-12-31',
                'currency' => 'GBP',
                'rounding' => 'nearest_pound',
            ],
            'status' => 'draft',
        ]);

        $this->actingAs($owner)
            ->get(route('filings.preview', $draft))
            ->assertOk()
            ->assertSee('Members’ full accounts')
            ->assertSee('Companies House filing copy')
            ->assertSee('Preview Trading Ltd');
    }

    public function test_another_user_cannot_open_the_preview(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '12345678',
            'company_name' => 'Private Preview Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'draft',
        ]);

        $this->actingAs($other)
            ->get(route('filings.preview', $draft))
            ->assertNotFound();
    }
}
