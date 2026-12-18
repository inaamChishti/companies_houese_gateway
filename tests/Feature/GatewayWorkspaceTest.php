<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\GatewaySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GatewayWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_lookup_page_requires_login(): void
    {
        $this->get(route('companies.lookup'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_dashboard_company_lookup_and_csv_template(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('companies.lookup'))->assertOk();
        $this->get(route('filings.template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=companies-house-accounts-template-sample-data.csv')
            ->assertSee('field,current_year,previous_year')
            ->assertSee('fixed_assets,10000,8000')
            ->assertSee('capital_and_reserves,22000,18000');
    }

    public function test_downloaded_sample_csv_can_be_uploaded_without_header_or_line_ending_errors(): void
    {
        $this->actingAs(User::factory()->create());

        $template = $this->get(route('filings.template'))->assertOk();
        $file = UploadedFile::fake()->createWithContent('sample-accounts.csv', $template->getContent());

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'company_status' => 'active',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ])->assertRedirect(route('filings.import'))
            ->assertSessionHas('status', 'CSV imported and preliminary financial checks passed for draft #1. Accountant approval is still required.');

        $draft = FilingDraft::firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertSame([], $draft->validation_errors);
        $this->assertCount(17, $draft->imported_figures);
        $this->assertSame(22000, $draft->calculated_figures['current_year']['net_assets']);
    }

    public function test_non_admin_cannot_open_gateway_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.gateway-settings.edit'))
            ->assertForbidden();
    }

    public function test_admin_can_open_gateway_settings(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.gateway-settings.edit'))
            ->assertOk();
    }

    public function test_admin_can_manage_accountant_reviewer_permissions_and_accountant_can_open_taxonomy_register(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)
            ->get(route('admin.accountant-reviewers.index'))
            ->assertOk()
            ->assertSee('Accountant reviewers');

        $reviewer = User::factory()->create();
        $this->put(route('admin.users.accountant-reviewer', $reviewer), ['is_accountant' => 1])
            ->assertRedirect();
        $this->assertTrue($reviewer->fresh()->is_accountant);

        $this->actingAs($reviewer->fresh())
            ->get(route('admin.taxonomy-mappings.index'))
            ->assertOk()
            ->assertSee('Taxonomy mapping register');
    }

    public function test_admin_settings_encrypt_api_credentials_at_rest(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->put(route('admin.gateway-settings.update'), [
            'companies_house_api_key' => 'sample-secret-api-key',
            'gateway_mode' => 'test',
            'sender_id' => 'sender-test',
            'presenter_id' => 'presenter-test',
            'presenter_authentication_code' => 'sample-presenter-secret',
            'accounts_taxonomy_version' => '',
            'supported_filing_variant' => '',
        ])->assertRedirect();

        $settings = GatewaySetting::firstOrFail();
        $this->assertSame('sample-secret-api-key', $settings->companies_house_api_key);
        $this->assertSame('sample-presenter-secret', $settings->presenter_authentication_code);
        $this->assertNotSame('sample-secret-api-key', DB::table('gateway_settings')->value('companies_house_api_key'));
    }

    public function test_company_lookup_calls_the_live_company_profile_endpoint_with_saved_key(): void
    {
        $this->actingAs(User::factory()->create());
        GatewaySetting::create(['companies_house_api_key' => 'fake-api-key']);
        Http::fake([
            'api.company-information.service.gov.uk/company/*' => Http::response([
                'company_name' => 'Example PLC',
                'company_number' => '00000006',
                'company_status' => 'active',
            ], 200),
        ]);

        $this->post(route('companies.lookup.search'), ['company_number' => '00000006'])
            ->assertOk()
            ->assertSee('Example PLC');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.company-information.service.gov.uk/company/00000006'
            && $request->hasHeader('Authorization'));
    }

    public function test_csv_import_shows_company_number_format_guidance_and_rejects_invalid_length(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('filings.import'))
            ->assertOk()
            ->assertSee('e.g. 01234567')
            ->assertSee('Exactly 8 digits for an England and Wales private company.');

        $this->from(route('filings.import'))->post(route('filings.import.store'), [
            'company_number' => '1234567',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
        ])->assertRedirect(route('filings.import'))
            ->assertSessionHasErrors([
                'company_number' => 'Enter an 8-digit England and Wales Companies House number, for example 01234567. Do not include spaces.',
            ]);
    }

    public function test_completed_developer_pack_csv_imports_and_calculates_both_years(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        $csv = file_get_contents(base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv'));
        $file = UploadedFile::fake()->createWithContent('completed_accounts.csv', $csv);

        $response = $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'company_status' => 'active',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ]);

        $draft = FilingDraft::firstOrFail();
        $response->assertRedirect(route('filings.import'));
        $this->assertSame('draft', $draft->status);
        $this->assertSame([], $draft->validation_errors);
        $this->assertSame(17500, $draft->calculated_figures['current_year']['net_current_assets']);
        $this->assertSame(14300, $draft->calculated_figures['previous_year']['net_current_assets']);
        $this->assertSame(22000, $draft->calculated_figures['current_year']['net_assets']);
        $this->assertSame(18000, $draft->calculated_figures['previous_year']['net_assets']);
        $this->assertSame(4000, $draft->calculated_figures['current_year']['profit_loss']);
        $this->assertSame(4000, $draft->calculated_figures['previous_year']['profit_loss']);

        $this->get(route('filings.show', $draft))
            ->assertOk()
            ->assertSee('Net current assets')
            ->assertSee('17,500')
            ->assertSee('4,000');

        $this->actingAs(User::factory()->create())
            ->get(route('filings.show', $draft))
            ->assertNotFound();
    }

    public function test_owner_can_delete_an_unapproved_filing_draft_from_the_import_page(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        $csv = file_get_contents(base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv'));
        $file = UploadedFile::fake()->createWithContent('completed_accounts.csv', $csv);

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ])->assertRedirect(route('filings.import'));

        $draft = FilingDraft::firstOrFail();

        $this->get(route('filings.import'))
            ->assertOk()
            ->assertSee(route('filings.destroy', $draft))
            ->assertSee('Delete');

        $this->delete(route('filings.destroy', $draft))
            ->assertRedirect(route('filings.import'))
            ->assertSessionHas('status', 'Filing draft #'.$draft->id.' deleted successfully.');

        $this->assertDatabaseMissing('filing_drafts', ['id' => $draft->id]);
    }

    public function test_user_cannot_delete_another_users_filing_draft(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        $csv = file_get_contents(base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv'));
        $file = UploadedFile::fake()->createWithContent('completed_accounts.csv', $csv);

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ]);

        $draft = FilingDraft::firstOrFail();

        $this->actingAs(User::factory()->create())
            ->delete(route('filings.destroy', $draft))
            ->assertNotFound();

        $this->assertDatabaseHas('filing_drafts', ['id' => $draft->id]);
    }

    public function test_csv_import_rejects_formula_injection_in_financial_values(): void
    {
        $this->actingAs(User::factory()->create());
        $csv = file_get_contents(base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv'));
        $csv = str_replace('turnover,90000,80000', 'turnover,=1+1,80000', $csv);
        $file = UploadedFile::fake()->createWithContent('formula.csv', $csv);

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ])->assertRedirect(route('filings.import'));

        $draft = FilingDraft::firstOrFail();
        $this->assertSame('import_errors', $draft->status);
        $this->assertStringContainsString('without commas, currency symbols, decimals or formulas', implode(' ', $draft->validation_errors));
    }

    public function test_csv_import_rejects_files_larger_than_two_megabytes(): void
    {
        $this->actingAs(User::factory()->create());
        $file = UploadedFile::fake()->create('too-large.csv', 2049, 'text/csv');

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ])->assertSessionHasErrors('accounts_csv');

        $this->assertDatabaseCount('filing_drafts', 0);
    }

    public function test_csv_import_rejects_a_balance_sheet_mismatch(): void
    {
        $this->actingAs(User::factory()->create());
        $csv = file_get_contents(base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv'));
        $csv = str_replace('capital_and_reserves,22000,18000', 'capital_and_reserves,22001,18000', $csv);
        $file = UploadedFile::fake()->createWithContent('mismatch.csv', $csv);

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ])->assertRedirect(route('filings.import'));

        $draft = FilingDraft::firstOrFail();
        $this->assertSame('import_errors', $draft->status);
        $this->assertStringContainsString('balance sheet does not balance', implode(' ', $draft->validation_errors));
    }

    public function test_csv_import_rejects_a_missing_comparative_value(): void
    {
        $this->actingAs(User::factory()->create());
        $csv = file_get_contents(base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv'));
        $csv = str_replace('staff_costs,40000,35000', 'staff_costs,40000,', $csv);
        $file = UploadedFile::fake()->createWithContent('missing-comparative.csv', $csv);

        $this->post(route('filings.import.store'), [
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'accounts_csv' => $file,
        ])->assertRedirect(route('filings.import'));

        $draft = FilingDraft::firstOrFail();
        $this->assertSame('import_errors', $draft->status);
        $this->assertStringContainsString('missing previous_year', implode(' ', $draft->validation_errors));
    }
}
