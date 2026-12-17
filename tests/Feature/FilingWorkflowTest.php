<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\FilingDraftChange;
use App\Models\FilingSubmissionEvent;
use App\Models\TaxonomyMapping;
use App\Models\User;
use App\Services\AccountsCsvImportService;
use App\Services\AccountsPackageService;
use App\Services\ArelleValidationService;
use App\Services\FilingSnapshotService;
use App\Services\IxbrlGenerationService;
use App\Services\SimulatedGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class FilingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeReadyDraft(User $owner, User $accountant): FilingDraft
    {
        $csv = base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv');
        $figures = app(AccountsCsvImportService::class)->parse($csv);

        TaxonomyMapping::query()->get()->each(function (TaxonomyMapping $mapping) {
            $mapping->forceFill([
                'status' => 'APPROVED',
                'verified_by' => 'test-accountant',
                'verified_at' => now(),
            ])->save();
        });

        return FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'company_auth_code' => 'ABC123',
            'company_status' => 'active',
            'period_start' => '2025-12-01',
            'period_end' => '2026-11-30',
            'imported_figures' => $figures['figures'],
            'calculated_figures' => $figures['calculated'],
            'validation_errors' => [],
            'status' => 'director_approved',
            'disclosures' => [
                'jurisdiction' => 'England and Wales',
                'legal_form' => 'Private limited by shares',
                'comparative_period_start' => '2024-12-01',
                'comparative_period_end' => '2025-11-30',
                'currency' => 'GBP',
                'rounding' => 'nearest_pound',
                'trading_confirmed' => 'yes',
                'excluded_entities_confirmed' => 'yes',
                'micro_eligibility_evidence' => 'Evidence reviewed for micro-entity eligibility.',
                'audit_exemption_basis' => 'Company meets the applicable audit exemption conditions.',
                'members_s476' => 'yes',
                'directors_responsibilities' => 'yes',
                'frs105_basis' => 'Prepared using FRS 105 and applicable amendments.',
                'employees_confirmed' => 'yes',
                'off_balance_sheet' => 'None identified after director enquiry.',
                'director_advances' => 'None.',
                'director_guarantees' => 'None.',
                'commitments_contingencies' => 'None identified.',
                'pension_group_commitments' => 'None identified.',
                'security' => 'No security given.',
                'going_concern_restating_matters' => 'No matters reported.',
                'filing_copy_basis' => 'full',
                'board_approval_date' => '2026-12-01',
                'signing_director' => $owner->name,
                'authorised_filer' => $owner->name,
                'submission_permission' => 'yes',
            ],
            'accountant_review_status' => 'approved',
            'accountant_reviewed_by' => $accountant->id,
            'accountant_reviewed_at' => now(),
            'director_name' => $owner->name,
            'director_approval_date' => '2026-12-01',
            'director_approved_at' => now(),
            'director_approved_by' => $owner->id,
        ]);
    }

    public function test_frc_2026_candidate_mapping_register_is_seeded_but_not_auto_approved(): void
    {
        $this->assertSame(26, TaxonomyMapping::count());

        $withinYear = TaxonomyMapping::where('field_code', 'creditors_due_within_one_year')->firstOrFail();
        $this->assertSame('core:Creditors', $withinYear->qname);
        $this->assertSame('core:WithinOneYear', $withinYear->dimensions[0]['member']);
        $this->assertSame('PENDING', $withinYear->status);

        $companyName = TaxonomyMapping::where('field_code', 'company_name')->firstOrFail();
        $this->assertSame('bus:EntityCurrentLegalOrRegisteredName', $companyName->qname);
        $this->assertSame('PENDING', $companyName->status);
        $technical = app(\App\Services\TaxonomyMappingService::class)->validateTechnicalRegister();
        $this->assertTrue($technical['valid'], json_encode($technical));
        $this->assertSame(26, $technical['checked']);
    }

    public function test_only_assigned_accountant_can_approve_a_taxonomy_mapping(): void
    {
        $mapping = TaxonomyMapping::firstOrFail();
        $payload = [
            'qname' => 'ch:TestConcept',
            'namespace' => 'https://example.test/taxonomy',
            'taxonomy_version' => 'TEST-TAXONOMY-1',
            'sign_rule' => 'as_reported',
            'status' => 'APPROVED',
        ];

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put(route('admin.taxonomy-mappings.update', $mapping), $payload)
            ->assertForbidden();

        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($accountant)
            ->put(route('admin.taxonomy-mappings.update', $mapping), $payload)
            ->assertRedirect();

        $this->assertSame('APPROVED', $mapping->fresh()->status);
        $this->assertSame($accountant->email, $mapping->fresh()->verified_by);
    }

    public function test_owner_linked_to_approved_snapshot_cannot_be_deleted(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);

        $this->expectException(LogicException::class);
        $owner->delete();
    }

    public function test_only_assigned_accountant_can_record_accountant_review(): void
    {
        $owner = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Ltd',
            'imported_figures' => [],
            'status' => 'draft',
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('filings.accountant-review', $draft), ['decision' => 'approved'])
            ->assertForbidden();

        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($accountant)
            ->post(route('filings.accountant-review', $draft), ['decision' => 'approved', 'notes' => 'Reviewed test data.'])
            ->assertRedirect();

        $this->assertSame('approved', $draft->fresh()->accountant_review_status);
        $this->assertSame($accountant->id, $draft->fresh()->accountant_reviewed_by);
    }

    public function test_snapshot_is_stored_with_sha256_and_is_immutable(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);

        $result = app(FilingSnapshotService::class)->create($draft->fresh());

        $this->assertSame(64, strlen($result['hash']));
        $this->assertDatabaseHas('filing_snapshots', [
            'filing_draft_id' => $draft->id,
            'version' => 1,
            'sha256' => $result['hash'],
        ]);
        $this->assertTrue(app(FilingSnapshotService::class)->verify($draft->fresh()));

        $this->expectException(LogicException::class);
        $locked = $draft->fresh();
        $locked->company_name = 'Tampered Ltd';
        $locked->save();
    }

    public function test_snapshot_hash_detects_database_tampering(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);

        DB::table('filing_drafts')->where('id', $draft->id)->update(['snapshot_hash' => str_repeat('0', 64)]);

        $this->assertFalse(app(FilingSnapshotService::class)->verify($draft->fresh()));
    }

    public function test_ixbrl_is_generated_from_the_frozen_snapshot_and_is_well_formed_xml(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);

        $relative = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $this->assertTrue(Storage::disk('local')->exists($relative));

        $document = new \DOMDocument;
        $this->assertTrue($document->loadXML(Storage::disk('local')->get($relative)));
        $this->assertSame('html', $document->documentElement->localName);
        $this->assertStringStartsWith('<?xml version="1.0"?>', Storage::disk('local')->get($relative));
        $generated = Storage::disk('local')->get($relative);
        $this->assertStringContainsString('<ix:nonNumeric', $generated);
        $this->assertStringContainsString('core:GeneralDescriptionAnyOff-balanceSheetArrangementsIncludingNaturePurposeFinancialImpactOnEntity', $generated);
        $this->assertStringContainsString('Going concern and critical estimates', $generated);
        $this->assertStringContainsString('Current year', $generated);
        $this->assertStringContainsString('00000006', $generated);
    }

    public function test_ixbrl_generation_creates_explicit_dimension_contexts_for_creditor_maturities(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);

        TaxonomyMapping::where('field_code', 'creditors_due_within_one_year')->firstOrFail()->forceFill([
            'dimensions' => [[
                'dimension' => 'core:FinancialInstrumentCurrentNon-currentDimension',
                'member' => 'core:WithinOneYear',
            ]],
        ])->save();

        app(FilingSnapshotService::class)->create($draft);
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);
        $relative = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $document = new \DOMDocument;
        $this->assertTrue($document->loadXML(Storage::disk('local')->get($relative)));

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('xbrli', 'http://www.xbrl.org/2003/instance');
        $xpath->registerNamespace('xbrldi', 'http://xbrl.org/2006/xbrldi');
        $this->assertSame('core:FinancialInstrumentCurrentNon-currentDimension', $xpath->evaluate('string((//xbrli:context[xbrli:scenario]/xbrli:scenario/xbrldi:explicitMember)[1]/@dimension)'));
        $this->assertSame('core:WithinOneYear', $xpath->evaluate('string((//xbrldi:explicitMember[text()="core:WithinOneYear"])[1])'));
        $this->assertSame('core:FinancialInstrumentCurrentNon-currentDimension', $xpath->evaluate('string((//xbrldi:explicitMember[text()="core:WithinOneYear"])[1]/@dimension)'));
    }

    public function test_arelle_service_reports_missing_binary_without_claiming_validation_passed(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);
        Storage::disk('local')->put('filings/'.$draft->id.'/draft.xhtml', '<html/>');
        $draft->forceFill(['ixbrl_path' => 'filings/'.$draft->id.'/draft.xhtml'])->save();
        config(['services.arelle.binary' => null]);

        $result = app(ArelleValidationService::class)->validate($draft->fresh());

        $this->assertFalse($result['passed']);
        $this->assertSame('not-installed', $result['engine']);
    }

    public function test_arelle_cli_runs_against_a_generated_ixbrl_instance_when_installed(): void
    {
        $binary = config('services.arelle.binary');
        if (! $binary || ! is_file($binary)) {
            $this->markTestSkipped('Arelle CLI is not installed in this environment.');
        }

        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);
        config(['services.companies_house.taxonomy_schema' => '../../../../companies houses/FRC-2026-Taxonomy-v1.0.0/FRC-2026-Taxonomy-v1.0.0/FRS-102/2026-01-01/FRS-102-2026-01-01.xsd']);
        app(IxbrlGenerationService::class)->generate($draft->fresh());

        $result = app(ArelleValidationService::class)->validate($draft->fresh());

        $this->assertTrue($result['passed'], json_encode($result));
        $this->assertSame('Arelle CLI', $result['engine']);
        $this->assertNotEmpty($result['file_sha256']);
    }

    public function test_govtalk_xml_envelope_contains_xsd_validated_form_submission_and_stays_test_only(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $draft->forceFill(['company_auth_code' => 'ABC123'])->save();
        $encryptedCode = DB::table('filing_drafts')->where('id', $draft->id)->value('company_auth_code');
        $this->assertNotSame('ABC123', $encryptedCode);
        app(FilingSnapshotService::class)->create($draft);
        $this->assertArrayNotHasKey('company_auth_code', $draft->fresh()->approved_snapshot);
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);
        config(['services.companies_house.xml' => [
            'mode' => 'test', 'test_flag' => '1', 'test_presenter_id' => '12345678901',
            'test_auth_value' => md5('synthetic-test-auth'), 'test_email' => 'gateway-test@example.test',
            'test_package_reference' => '0012', 'test_contact_name' => 'Test Contact',
            'test_contact_number' => '01234567890',
            'form_submission_schema' => resource_path('schemas/companies-house/FormSubmission-v2-11.xsd'),
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);
        $relativeIxbrl = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $absoluteIxbrl = Storage::disk('local')->path($relativeIxbrl);
        $draft->forceFill([
            'ixbrl_validation' => [
                'passed' => true,
                'engine' => 'test fixture',
                'file_sha256' => hash_file('sha256', $absoluteIxbrl),
            ],
        ])->save();

        $package = app(AccountsPackageService::class)->build($draft->fresh());
        $xml = Storage::disk('local')->get($package);
        $document = new \DOMDocument;

        $this->assertTrue($document->loadXML($xml));
        $this->assertSame('GovTalkMessage', $document->documentElement->localName);
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('gov', 'http://www.govtalk.gov.uk/CM/envelope');
        $xpath->registerNamespace('ch', 'http://xmlgw.companieshouse.gov.uk/Header');
        $this->assertSame('Accounts', $xpath->evaluate('string(//gov:Class)'));
        $this->assertSame('1', $xpath->evaluate('string(//gov:GatewayTest)'));
        $this->assertSame('AA', $xpath->evaluate('string(//ch:FormIdentifier)'));
        $this->assertSame('0012', $xpath->evaluate('string(//ch:PackageReference)'));
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $xpath->evaluate('string(//ch:SubmissionNumber)'));
        $this->assertMatchesRegularExpression('/^[A-F0-9]{24}$/', $xpath->evaluate('string(//gov:TransactionID)'));
        $this->assertNotSame('', $xpath->evaluate('string(//ch:Document/ch:Data)'));
        $this->assertSame('application/xml', $xpath->evaluate('string(//ch:Document/ch:ContentType)'));
        $this->assertSame(md5('12345678901'), $xpath->evaluate('string(//gov:SenderID)'));
        $this->assertSame(md5('synthetic-test-auth'), $xpath->evaluate('string(//gov:Authentication/gov:Value)'));
        $this->assertStringNotContainsString('ABC123', $draft->fresh()->snapshot_hash);

        $firstNumber = $draft->fresh()->gateway_submission_number;
        app(AccountsPackageService::class)->build($draft->fresh());
        $this->assertNotSame($firstNumber, $draft->fresh()->gateway_submission_number);
    }

    public function test_director_approval_requires_the_named_signing_director_and_ready_disclosures(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $draft->forceFill(['director_approved_at' => null, 'director_approved_by' => null])->save();

        $this->post(route('filings.director-approval', $draft), [
            'director_name_confirmation' => $owner->name,
            'confirm' => '1',
        ])->assertRedirect();

        $this->assertNotNull($draft->fresh()->director_approved_at);
        $this->assertSame($owner->id, $draft->fresh()->director_approved_by);
    }

    public function test_saving_disclosures_invalidates_previous_accountant_and_director_approvals(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);

        $payload = $draft->disclosures;
        $payload['micro_eligibility_evidence'] = 'Updated eligibility evidence and supporting calculations.';
        $this->put(route('filings.disclosures.save', $draft), $payload)->assertRedirect();

        $updated = $draft->fresh();
        $this->assertSame('pending', $updated->accountant_review_status);
        $this->assertNull($updated->accountant_reviewed_at);
        $this->assertNull($updated->director_approved_at);
    }

    public function test_new_micro_thresholds_apply_to_comparative_year_and_two_year_rule_is_applied(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $figures = $draft->imported_figures;

        $figures['turnover']['current_year'] = 1200000;
        $figures['fixed_assets']['current_year'] = 300000;
        $figures['current_assets']['current_year'] = 300000;
        $figures['average_employees']['current_year'] = 12;

        $figures['turnover']['previous_year'] = 900000;
        $figures['fixed_assets']['previous_year'] = 250000;
        $figures['current_assets']['previous_year'] = 200000;
        $figures['average_employees']['previous_year'] = 12;

        $draft->forceFill(['imported_figures' => $figures])->save();
        $result = app(\App\Services\MicroEntityEligibilityService::class)->evaluate($draft->fresh());

        $this->assertSame('from_2025_04_06_transitional', $result['periods']['previous_year']['threshold_version']);
        $this->assertFalse($result['periods']['current_year']['eligible']);
        $this->assertTrue($result['periods']['previous_year']['eligible']);
        $this->assertTrue($result['current_year_qualifies']);
        $this->assertFalse($result['both_years_fail']);
        $figures['turnover']['current_year'] = 900000;
        $figures['fixed_assets']['current_year'] = 450000;
        $figures['current_assets']['current_year'] = 0;
        $figures['average_employees']['current_year'] = 9;
        $figures['turnover']['previous_year'] = 1200000;
        $figures['fixed_assets']['previous_year'] = 600000;
        $figures['current_assets']['previous_year'] = 0;
        $figures['average_employees']['previous_year'] = 12;
        $draft->forceFill(['imported_figures' => $figures])->save();
        $result = app(\App\Services\MicroEntityEligibilityService::class)->evaluate($draft->fresh());
        $this->assertTrue($result['periods']['current_year']['eligible']);
        $this->assertFalse($result['periods']['previous_year']['eligible']);
        $this->assertFalse($result['current_year_qualifies']);
        $this->assertTrue($result['review_required']);

    }

    public function test_company_auth_code_is_encrypted_and_not_in_snapshot_or_change_history(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);

        $storedValue = DB::table('filing_drafts')->where('id', $draft->id)->value('company_auth_code');
        $this->assertNotSame('ABC123', $storedValue);
        $this->assertSame('ABC123', $draft->fresh()->company_auth_code);

        $result = app(FilingSnapshotService::class)->create($draft->fresh());
        $this->assertArrayNotHasKey('company_auth_code', $result['snapshot']);
        $this->assertStringNotContainsString('ABC123', json_encode($draft->changes()->get()));
    }

    public function test_production_xml_envelope_generation_is_blocked_even_if_test_package_is_configured(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);
        $relative = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $absolute = Storage::disk('local')->path($relative);
        $draft->forceFill(['ixbrl_validation' => [
            'passed' => true,
            'engine' => 'test fixture',
            'file_sha256' => hash_file('sha256', $absolute),
        ]])->save();

        config(['services.companies_house.xml' => [
            'mode' => 'production',
            'test_flag' => '1',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => md5('synthetic-test-auth'),
            'test_email' => 'gateway-test@example.test',
            'test_package_reference' => '0012',
            'form_submission_schema' => resource_path('schemas/companies-house/FormSubmission-v2-11.xsd'),
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);

        $this->expectException(RuntimeException::class);
        app(AccountsPackageService::class)->build($draft->fresh());
    }

    public function test_filing_draft_change_history_is_append_only(): void
    {
        $owner = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Ltd',
            'imported_figures' => [],
            'status' => 'draft',
        ]);
        $change = FilingDraftChange::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'action' => 'test_event',
            'before_data' => [],
            'after_data' => ['value' => 'original'],
        ]);

        $this->expectException(LogicException::class);
        $change->action = 'tampered';
        $change->save();
    }

    public function test_simulated_submission_is_idempotent_and_keeps_append_only_status_history(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);

        Storage::disk('local')->put('filings/'.$draft->id.'/test-package.xml', '<AccountsPackage/>');
        $path = 'filings/'.$draft->id.'/test-package.xml';
        $draft->forceFill([
            'package_path' => $path,
            'package_hash' => hash('sha256', Storage::disk('local')->get($path)),
        ])->save();

        $gateway = app(SimulatedGatewayService::class);
        $first = $gateway->submit($draft->fresh(), $owner);
        $again = $gateway->submit($draft->fresh(), $owner);
        $this->assertSame($first->id, $again->id);

        $gateway->poll($first, $owner);
        $gateway->poll($first->fresh(), $owner);

        $this->assertSame('accepted', $first->fresh()->status);
        $this->assertSame(3, FilingSubmissionEvent::where('filing_submission_id', $first->id)->count());

        $event = FilingSubmissionEvent::firstOrFail();
        $this->expectException(LogicException::class);
        $event->delete();
    }
}
