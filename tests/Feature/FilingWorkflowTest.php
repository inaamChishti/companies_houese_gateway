<?php

namespace Tests\Feature;

use App\Models\FilingDraft;
use App\Models\FilingDraftChange;
use App\Models\FilingSubmission;
use App\Models\FilingSubmissionEvent;
use App\Models\TaxonomyMapping;
use App\Models\User;
use App\Services\AccountsCsvImportService;
use App\Services\AccountsPackageService;
use App\Services\ArelleValidationService;
use App\Services\CompaniesHouseStatusPollingService;
use App\Services\CompaniesHouseTestGatewayService;
use App\Services\FilingReadinessService;
use App\Services\FilingSnapshotService;
use App\Services\IxbrlFactsReconciliationService;
use App\Services\IxbrlGenerationService;
use App\Services\SimulatedGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class FilingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeReadyDraft(User $owner, User $accountant, string $accountantsReportAttached = 'no'): FilingDraft
    {
        $csv = base_path('companies houses/Companies_House_Developer_Pack/03_completed_accounts.csv');
        $figures = app(AccountsCsvImportService::class)->parse($csv);

        TaxonomyMapping::query()->get()->each(function (TaxonomyMapping $mapping) {
            $dimensions = $mapping->dimensions;
            if ($mapping->field_code === 'metadata_accounts_status') {
                $dimensions = [[
                    'dimension' => 'bus:AccountsStatusDimension',
                    'context_element' => 'segment',
                ]];
            }
            $mapping->forceFill([
                'dimensions' => $dimensions,
                'status' => 'APPROVED',
                'verified_by' => 'test-accountant',
                'verified_at' => now(),
                'verification_notes' => 'Automated test fixture only; no real accountant approval is represented.',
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
                'previous_company_name_changed' => 'no',
                'previous_company_name' => '',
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
                'company_s477_confirmed' => 'yes',
                'members_s476' => 'yes',
                'directors_responsibilities' => 'yes',
                'micro_entity_provisions_confirmed' => 'yes',
                'accountants_report_attached' => $accountantsReportAttached,
                'frs105_basis' => 'Prepared using FRS 105 and applicable amendments.',
                'employees_confirmed' => 'yes',
                'off_balance_sheet' => 'None identified after director enquiry.',
                'director_advances' => 'None.',
                'director_guarantees' => 'None.',
                'director_guarantees_paid_or_incurred' => 'None paid or incurred during the year.',
                'director_guarantees_paid_amount' => '0',
                'director_guarantees_paid_amount_previous' => '0',
                'commitments_contingencies' => 'None identified.',
                'contingencies_details' => 'No contingent liabilities identified.',
                'pension_group_commitments' => 'None identified.',
                'security' => 'No security given.',
                'going_concern_restating_matters' => 'No matters reported.',
                'filing_copy_basis' => 'full',
                'filing_copy_omission_statement' => 'Full copy selected; no abridgement omissions apply.',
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
        $this->assertSame(44, TaxonomyMapping::count());
        $this->assertSame('PENDING', TaxonomyMapping::where('field_code', 'disclosure_director_advances')->value('status'));
        $this->assertSame('direp:GeneralDescriptionAdvancesCreditsToDirectorsIncludingTermsInterestRates', TaxonomyMapping::where('field_code', 'disclosure_director_advances')->value('qname'));

        $withinYear = TaxonomyMapping::where('field_code', 'creditors_due_within_one_year')->firstOrFail();
        $this->assertSame('core:Creditors', $withinYear->qname);
        $this->assertSame('core:WithinOneYear', $withinYear->dimensions[0]['member']);
        $this->assertSame('PENDING', $withinYear->status);

        $companyName = TaxonomyMapping::where('field_code', 'company_name')->firstOrFail();
        $this->assertSame('bus:EntityCurrentLegalOrRegisteredName', $companyName->qname);
        $this->assertSame('PENDING', $companyName->status);
        $technical = app(\App\Services\TaxonomyMappingService::class)->validateTechnicalRegister();
        $this->assertTrue($technical['valid']);
        $this->assertSame([], $technical['invalid_fields']);
        $this->assertSame(44, $technical['checked']);
    }

    public function test_only_assigned_accountant_can_approve_a_taxonomy_mapping(): void
    {
        $mapping = TaxonomyMapping::firstOrFail();
        $payload = [
            'qname' => $mapping->qname,
            'namespace' => $mapping->namespace,
            'taxonomy_version' => $mapping->taxonomy_version,
            'sign_rule' => $mapping->sign_rule,
            'dimensions' => $mapping->dimensions ? json_encode($mapping->dimensions) : '',
            'verification_notes' => 'Reviewed concept meaning, context, sign rule and dimensional relationship against the configured taxonomy.',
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
        $this->assertNotNull($mapping->fresh()->verified_at);
        $this->assertStringContainsString('Reviewed concept meaning', $mapping->fresh()->verification_notes);
        $this->assertTrue($mapping->fresh()->isUsable());
    }

    public function test_assigned_accountant_can_save_pending_taxonomy_verification_notes_without_approving(): void
    {
        $mapping = TaxonomyMapping::firstOrFail();
        $accountant = User::factory()->create(['is_accountant' => true]);

        $this->actingAs($accountant)
            ->put(route('admin.taxonomy-mappings.update', $mapping), [
                'qname' => $mapping->qname,
                'namespace' => $mapping->namespace,
                'taxonomy_version' => $mapping->taxonomy_version,
                'sign_rule' => $mapping->sign_rule,
                'dimensions' => $mapping->dimensions ? json_encode($mapping->dimensions) : '',
                'verification_notes' => 'Checked taxonomy concept and dimensions; formal approval is still pending.',
                'status' => 'PENDING',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Taxonomy mapping saved.');

        $this->assertSame('PENDING', $mapping->fresh()->status);
        $this->assertNull($mapping->fresh()->verified_by);
        $this->assertNull($mapping->fresh()->verified_at);
        $this->assertSame('Checked taxonomy concept and dimensions; formal approval is still pending.', $mapping->fresh()->verification_notes);
    }
    public function test_taxonomy_mapping_cannot_be_approved_without_accountant_verification_notes(): void
    {
        $mapping = TaxonomyMapping::firstOrFail();
        $accountant = User::factory()->create(['is_accountant' => true]);

        $this->actingAs($accountant)
            ->put(route('admin.taxonomy-mappings.update', $mapping), [
                'qname' => $mapping->qname,
                'namespace' => $mapping->namespace,
                'taxonomy_version' => $mapping->taxonomy_version,
                'sign_rule' => $mapping->sign_rule,
                'dimensions' => $mapping->dimensions ? json_encode($mapping->dimensions) : '',
                'verification_notes' => '',
                'status' => 'APPROVED',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame('PENDING', $mapping->fresh()->status);
        $this->assertNull($mapping->fresh()->verified_by);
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

    public function test_assigned_accountant_can_open_review_queue_and_review_another_users_draft(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Queue Example Ltd',
            'imported_figures' => [],
            'disclosures' => ['jurisdiction' => 'England and Wales'],
            'accountant_review_status' => 'pending',
            'status' => 'draft',
        ]);

        $this->actingAs($accountant)
            ->get(route('approval.index'))
            ->assertOk()
            ->assertSee('Queue Example Ltd')
            ->assertSee(route('filings.show', $draft));

        $this->actingAs($accountant)
            ->get(route('filings.show', $draft))
            ->assertOk()
            ->assertSee('Accountant review');
    }

    public function test_unassigned_user_cannot_open_accountant_review_queue(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('approval.index'))
            ->assertForbidden();
    }

    public function test_end_to_end_director_approval_snapshot_and_ixbrl_preparation_uses_only_local_fixture_data(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $draft->forceFill([
            'director_approved_at' => null,
            'director_approved_by' => null,
            'status' => 'draft',
        ])->save();

        $this->post(route('filings.director-approval', $draft), [
            'confirm' => '1',
            'director_name_confirmation' => $owner->name,
        ])->assertRedirect();
        $this->assertSame('director_approved', $draft->fresh()->status);

        $this->post(route('filings.snapshot', $draft))->assertRedirect();
        $draft->refresh();
        $this->assertSame('approved_snapshot', $draft->status);
        $this->assertTrue(app(FilingSnapshotService::class)->verify($draft));

        config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);
        $ixbrlPath = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $this->assertTrue(Storage::disk('local')->exists($ixbrlPath));
        $this->assertNull($draft->fresh()->ixbrl_validation);
        $this->assertNull($draft->fresh()->package_path);
        $this->assertSame('ixbrl_generated', $draft->fresh()->status);
    }

    public function test_accounts_status_dimension_member_is_selected_per_filing_from_accountants_report_disclosure(): void
    {
        foreach (['no' => 'bus:AuditExempt-NoAccountantsReport', 'yes' => 'bus:AuditExemptWithAccountantsReport'] as $attached => $expectedMember) {
            $owner = User::factory()->create();
            $accountant = User::factory()->create(['is_accountant' => true]);
            $draft = $this->makeReadyDraft($owner, $accountant, $attached);
            $this->actingAs($owner);
            $snapshot = app(FilingSnapshotService::class)->create($draft);
            $this->assertSame('bus:AccountsStatusDimension', $snapshot['snapshot']['taxonomy_mappings'][array_search('metadata_accounts_status', array_column($snapshot['snapshot']['taxonomy_mappings'], 'field_code'), true)]['dimensions'][0]['dimension']);
            config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);
            $path = app(IxbrlGenerationService::class)->generate($draft->fresh());
            $this->assertStringContainsString($expectedMember, Storage::disk('local')->get($path));
        }
    }

    public function test_snapshot_is_blocked_when_required_taxonomy_mapping_is_not_accountant_approved(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $draft = $this->makeReadyDraft($owner, $accountant);

        TaxonomyMapping::where('field_code', 'turnover')->firstOrFail()->forceFill([
            'status' => 'PENDING',
            'verified_by' => null,
            'verified_at' => null,
            'verification_notes' => null,
        ])->save();

        try {
            app(FilingSnapshotService::class)->create($draft->fresh());
            $this->fail('Snapshot creation must be blocked until all required mappings are approved.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('accountant-approved', $exception->getMessage());
        }

        $this->assertNull($draft->fresh()->approved_snapshot);
        $this->assertDatabaseMissing('filing_snapshots', ['filing_draft_id' => $draft->id]);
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
        $this->assertStringContainsString('direp:GeneralDescriptionAdvancesCreditsToDirectorsIncludingTermsInterestRates', $generated);
        $this->assertStringContainsString('core:DescriptionFinancialCommitmentsOtherThanCapitalCommitments', $generated);
        $this->assertStringContainsString('core:GeneralDescriptionContingentLiabilitiesIncludingFinancialEffectUncertaintiesPossibleReimbursement', $generated);
        $this->assertSame(2, substr_count($generated, 'name="direp:AmountPaidLiabilityIncurredInFulfillingGuaranteesDirectors"'));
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
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/frs105.xsd']);
        app(IxbrlGenerationService::class)->generate($draft->fresh());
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
            'test_auth_value' => 'synthetic-test-auth', 'test_email' => 'gateway-test@example.test',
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
        $this->assertSame('Accounts', $xpath->evaluate('string(//ch:FormIdentifier)'));
        $this->assertSame('0012', $xpath->evaluate('string(//ch:PackageReference)'));
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $xpath->evaluate('string(//ch:SubmissionNumber)'));
        $this->assertMatchesRegularExpression('/^[A-F0-9]{24}$/', $xpath->evaluate('string(//gov:TransactionID)'));
        $this->assertNotSame('', $xpath->evaluate('string(//ch:Document/ch:Data)'));
        $this->assertSame('application/xml', $xpath->evaluate('string(//ch:Document/ch:ContentType)'));
        $this->assertSame(md5('12345678901'), $xpath->evaluate('string(//gov:SenderID)'));
        $this->assertSame('clear', $xpath->evaluate('string(//gov:Authentication/gov:Method)'));
        $this->assertSame(strtolower(md5('synthetic-test-auth')), $xpath->evaluate('string(//gov:Authentication/gov:Value)'));
        $this->assertStringNotContainsString('ABC123', $draft->fresh()->snapshot_hash);

        $firstNumber = (int) $draft->fresh()->gateway_submission_number;
        app(AccountsPackageService::class)->build($draft->fresh());
        $this->assertSame($firstNumber + 1, (int) $draft->fresh()->gateway_submission_number);

        // A separate draft must receive the next global sequence value, not reuse a prior number.
        $secondDraft = $this->makeReadyDraft($owner, $accountant);
        $secondDraft->forceFill(['company_auth_code' => 'XYZ789'])->save();
        app(FilingSnapshotService::class)->create($secondDraft->fresh());
        $secondIxbrl = app(IxbrlGenerationService::class)->generate($secondDraft->fresh());
        $secondAbsolute = Storage::disk('local')->path($secondIxbrl);
        $secondDraft->forceFill(['ixbrl_validation' => [
            'passed' => true,
            'engine' => 'test fixture',
            'file_sha256' => hash_file('sha256', $secondAbsolute),
        ]])->save();
        app(AccountsPackageService::class)->build($secondDraft->fresh());

        $this->assertSame($firstNumber + 2, (int) $secondDraft->fresh()->gateway_submission_number);
        $this->assertNotSame($draft->fresh()->gateway_submission_number, $secondDraft->fresh()->gateway_submission_number);
    }

    public function test_companies_house_test_transmission_is_disabled_by_default(): void
    {
        $owner = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'draft',
        ]);
        config(['services.companies_house.xml.allow_test_submission' => false]);
        Http::fake();

        try {
            app(CompaniesHouseTestGatewayService::class)->submit($draft, $owner);
            $this->fail('Transmission must remain disabled unless explicitly enabled.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('transmission is disabled', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_companies_house_test_gateway_rejects_doctype_package_before_any_http_request(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);

        $xml = '<!DOCTYPE package [<!ENTITY xxe SYSTEM "file:///C:/Windows/win.ini">]><package>&xxe;</package>';
        Storage::disk('local')->put('filings/'.$draft->id.'/malicious.xml', $xml);
        $draft->forceFill([
            'package_path' => 'filings/'.$draft->id.'/malicious.xml',
            'package_hash' => hash('sha256', $xml),
        ])->save();

        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'allow_test_submission' => true,
        ]]);
        Http::fake();

        try {
            app(CompaniesHouseTestGatewayService::class)->submit($draft->fresh(), $owner);
            $this->fail('A package containing a document type declaration must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Document type declarations are not permitted', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_companies_house_acknowledgement_is_recorded_as_pending_manual_review(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);

        app(FilingSnapshotService::class)->create($draft);
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/taxonomy.xsd']);
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'allow_test_submission' => true,
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'test_email' => 'gateway-test@example.test',
            'test_package_reference' => '0012',
            'form_submission_schema' => resource_path('schemas/companies-house/FormSubmission-v2-11.xsd'),
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);

        $ixbrl = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $absoluteIxbrl = Storage::disk('local')->path($ixbrl);
        $draft->forceFill(['ixbrl_validation' => [
            'passed' => true,
            'engine' => 'test fixture',
            'file_sha256' => hash_file('sha256', $absoluteIxbrl),
        ]])->save();
        app(AccountsPackageService::class)->build($draft->fresh());

        $acknowledgement = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope">'
            .'<EnvelopeVersion>2.0</EnvelopeVersion><Header><MessageDetails>'
            .'<Class>Accounts</Class><Qualifier>acknowledgement</Qualifier>'
            .'<TransactionID>ABCDEF0123456789ABCDEF01</TransactionID>'
            .'</MessageDetails></Header><GovTalkDetails><Keys/></GovTalkDetails></GovTalkMessage>';
        Http::fake([
            'xmlgw.companieshouse.gov.uk/*' => Http::response($acknowledgement, 200, ['Content-Type' => 'text/xml']),
        ]);

        $submission = app(CompaniesHouseTestGatewayService::class)->submit($draft->fresh(), $owner);

        $this->assertSame('pending_review', $submission->status);
        $this->assertSame('acknowledgement', data_get($submission->response_metadata, 'qualifier'));
    }

    public function test_companies_house_status_polling_is_disabled_by_default_and_sends_no_http_request(): void
    {
        $owner = User::factory()->create();
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'xml_payload_prepared',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-disabled-default'),
            'submission_reference' => 'CH-TEST-000123',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF01',
            'request_metadata' => ['submission_number' => '000123', 'test_flag' => '1'],
            'response_metadata' => [],
            'submitted_at' => now(),
        ]);

        config(['services.companies_house.xml.allow_test_submission' => false]);
        Http::fake();

        try {
            app(CompaniesHouseStatusPollingService::class)->poll($submission, $owner);
            $this->fail('External status polling must remain disabled by default.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('disabled', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_companies_house_status_polling_uses_official_request_shape_and_records_acceptance(): void
    {
        $owner = User::factory()->create();
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'allow_test_submission' => true,
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => FilingDraft::create([
                'user_id' => $owner->id,
                'company_number' => '00000006',
                'company_name' => 'Example Trading Ltd',
                'imported_figures' => [],
                'calculated_figures' => [],
                'validation_errors' => [],
                'status' => 'xml_payload_prepared',
            ])->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-test-acceptance'),
            'submission_reference' => 'CH-TEST-000123',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF01',
            'request_metadata' => ['submission_number' => '000123', 'test_flag' => '1'],
            'response_metadata' => ['qualifier' => 'acknowledgement'],
            'submitted_at' => now(),
        ]);

        $statusResponse = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope">'
            .'<EnvelopeVersion>1.0</EnvelopeVersion><Header><MessageDetails>'
            .'<Class>GetSubmissionStatus</Class><Qualifier>request</Qualifier>'
            .'</MessageDetails></Header><GovTalkDetails><Keys/></GovTalkDetails>'
            .'<Body><SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk">'
            .'<Status><SubmissionNumber>000123</SubmissionNumber><StatusCode>ACCEPT</StatusCode>'
            .'<CompanyNumber>00000006</CompanyNumber><Rejections/></Status>'
            .'</SubmissionStatus></Body></GovTalkMessage>';
        Http::fake([
            'xmlgw.companieshouse.gov.uk/*' => Http::response($statusResponse, 200, ['Content-Type' => 'text/xml']),
        ]);

        $result = app(CompaniesHouseStatusPollingService::class)->poll($submission, $owner);

        $this->assertSame('accepted', $result->status);
        $this->assertSame('ACCEPT', data_get($result->response_metadata, 'status_code'));
        $this->assertSame(1, $result->poll_count);
        $this->assertNotNull($result->completed_at);
        $this->assertDatabaseHas('filing_submission_events', [
            'filing_submission_id' => $submission->id,
            'to_status' => 'accepted',
        ]);
        Http::assertSent(fn ($request) => str_contains($request->body(), '<Class>GetSubmissionStatus</Class>')
            && str_contains($request->body(), '<SubmissionNumber>000123</SubmissionNumber>')
            && str_contains($request->body(), '<PresenterID>12345678901</PresenterID>'));
    }

    public function test_status_polling_rejects_a_response_for_a_different_company(): void
    {
        $owner = User::factory()->create();
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'allow_test_submission' => true,
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'xml_payload_prepared',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-company-mismatch'),
            'submission_reference' => 'CH-TEST-000128',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF06',
            'request_metadata' => ['submission_number' => '000128', 'test_flag' => '1'],
            'submitted_at' => now(),
        ]);
        $response = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope"><Body>'
            .'<SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk"><Status>'
            .'<SubmissionNumber>000128</SubmissionNumber><StatusCode>ACCEPT</StatusCode>'
            .'<CompanyNumber>00000007</CompanyNumber><Rejections/>'
            .'</Status></SubmissionStatus></Body></GovTalkMessage>';
        Http::fake(['xmlgw.companieshouse.gov.uk/*' => Http::response($response, 200, ['Content-Type' => 'text/xml'])]);

        try {
            app(CompaniesHouseStatusPollingService::class)->poll($submission, $owner);
            $this->fail('A status response for another company must not update this filing.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('does not match the company on this submission', $exception->getMessage());
        }

        $this->assertSame('pending_review', $submission->fresh()->status);
        $this->assertSame(0, $submission->fresh()->poll_count);
    }

    public function test_companies_house_status_polling_handles_pending_then_rejection(): void
    {
        $owner = User::factory()->create();
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'allow_test_submission' => true,
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'xml_payload_prepared',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-test-pending-reject'),
            'submission_reference' => 'CH-TEST-000124',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF02',
            'request_metadata' => ['submission_number' => '000124', 'test_flag' => '1'],
            'submitted_at' => now(),
        ]);

        $pending = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope"><Body>'
            .'<SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk"><Status>'
            .'<SubmissionNumber>000124</SubmissionNumber><StatusCode>PENDING</StatusCode>'
            .'</Status></SubmissionStatus></Body></GovTalkMessage>';
        $rejected = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope"><Body>'
            .'<SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk"><Status>'
            .'<SubmissionNumber>000124</SubmissionNumber><StatusCode>REJECT</StatusCode>'
            .'<Rejections><Reject><RejectCode>101</RejectCode><Description>Example validation rejection</Description></Reject></Rejections>'
            .'</Status></SubmissionStatus></Body></GovTalkMessage>';
        Http::fakeSequence('xmlgw.companieshouse.gov.uk/*')
            ->push($pending, 200, ['Content-Type' => 'text/xml'])
            ->push($rejected, 200, ['Content-Type' => 'text/xml']);

        $poller = app(CompaniesHouseStatusPollingService::class);
        $first = $poller->poll($submission, $owner);
        $this->assertSame('pending_review', $first->status);
        $this->assertNull($first->completed_at);

        $second = $poller->poll($first, $owner);
        $this->assertSame('rejected', $second->status);
        $this->assertSame('Example validation rejection', data_get($second->response_metadata, 'rejections.0.description'));
        $this->assertSame(2, $second->poll_count);
        $this->assertNotNull($second->completed_at);
    }

    public function test_companies_house_status_polling_handles_parked_and_internal_failure(): void
    {
        $owner = User::factory()->create();
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'allow_test_submission' => true,
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'xml_payload_prepared',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-test-parked-failure'),
            'submission_reference' => 'CH-TEST-000126',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF04',
            'request_metadata' => ['submission_number' => '000126', 'test_flag' => '1'],
            'submitted_at' => now(),
        ]);

        $parked = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope"><Body>'
            .'<SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk"><Status>'
            .'<SubmissionNumber>000126</SubmissionNumber><StatusCode>PARKED</StatusCode>'
            .'</Status></SubmissionStatus></Body></GovTalkMessage>';
        $internalFailure = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope"><Body>'
            .'<SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk"><Status>'
            .'<SubmissionNumber>000126</SubmissionNumber><StatusCode>INTERNAL_FAILURE</StatusCode>'
            .'</Status></SubmissionStatus></Body></GovTalkMessage>';
        Http::fakeSequence('xmlgw.companieshouse.gov.uk/*')
            ->push($parked, 200, ['Content-Type' => 'text/xml'])
            ->push($internalFailure, 200, ['Content-Type' => 'text/xml']);

        $poller = app(CompaniesHouseStatusPollingService::class);
        $parkedResult = $poller->poll($submission, $owner);
        $this->assertSame('pending_review', $parkedResult->status);
        $this->assertSame('PARKED', data_get($parkedResult->response_metadata, 'status_code'));
        $this->assertNull($parkedResult->completed_at);

        $failureResult = $poller->poll($parkedResult, $owner);
        $this->assertSame('failed', $failureResult->status);
        $this->assertSame('INTERNAL_FAILURE', data_get($failureResult->response_metadata, 'status_code'));
        $this->assertNotNull($failureResult->completed_at);
        $this->assertSame(2, $failureResult->poll_count);
    }

    public function test_status_polling_transport_timeout_sets_unknown_and_can_be_reconciled_by_a_later_poll(): void
    {
        $owner = User::factory()->create();
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'allow_test_submission' => true,
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);
        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'xml_payload_prepared',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-timeout-reconcile'),
            'submission_reference' => 'CH-TEST-000127',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF05',
            'request_metadata' => ['submission_number' => '000127', 'test_flag' => '1'],
            'submitted_at' => now(),
        ]);

        $pending = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope"><Body>'
            .'<SubmissionStatus xmlns="http://xmlgw.companieshouse.gov.uk"><Status>'
            .'<SubmissionNumber>000127</SubmissionNumber><StatusCode>PENDING</StatusCode>'
            .'</Status></SubmissionStatus></Body></GovTalkMessage>';
        $pollAttempt = 0;
        Http::fake(['xmlgw.companieshouse.gov.uk/*' => function () use (&$pollAttempt, $pending) {
            if ($pollAttempt++ === 0) {
                throw new \Illuminate\Http\Client\ConnectionException('Synthetic connection timeout.');
            }

            return Http::response($pending, 200, ['Content-Type' => 'text/xml']);
        }]);
        $poller = app(CompaniesHouseStatusPollingService::class);
        $unknown = $poller->poll($submission, $owner);
        $this->assertSame('unknown', $unknown->status);
        $this->assertSame(1, $unknown->poll_count);
        $this->assertNull($unknown->completed_at);

        $reconciled = $poller->poll($unknown, $owner);
        $this->assertSame('pending_review', $reconciled->status);
        $this->assertSame(2, $reconciled->poll_count);
        $this->assertNull($reconciled->completed_at);
    }

    public function test_previous_company_name_is_required_only_when_name_change_is_declared(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $disclosures = $draft->disclosures;
        $disclosures['previous_company_name_changed'] = 'yes';
        $disclosures['previous_company_name'] = '';
        $draft->forceFill(['disclosures' => $disclosures])->save();

        $issues = app(FilingReadinessService::class)->check($draft->fresh());
        $this->assertContains('Previous registered company name is required when the company name changed.', $issues);

        $disclosures['previous_company_name'] = 'Former Trading Limited';
        $draft->forceFill(['disclosures' => $disclosures])->save();
        $issues = app(FilingReadinessService::class)->check($draft->fresh());
        $this->assertNotContains('Previous registered company name is required when the company name changed.', $issues);
    }

    public function test_future_board_approval_date_blocks_filing_readiness(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $disclosures = $draft->disclosures;
        $disclosures['board_approval_date'] = now()->addDay()->toDateString();
        $draft->forceFill(['disclosures' => $disclosures])->save();

        $issues = app(FilingReadinessService::class)->check($draft->fresh());
        $this->assertContains('Board approval date cannot be in the future.', $issues);
    }

    public function test_filing_readiness_rejects_non_ew_company_numbers_and_unfinished_periods(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $draft = $this->makeReadyDraft($owner, $accountant);
        $draft->forceFill([
            'company_number' => 'SC123456',
            'period_start' => now()->subMonths(11)->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ])->save();

        $issues = app(FilingReadinessService::class)->check($draft->fresh());
        $this->assertContains('An eight-digit England and Wales Companies House company number is required.', $issues);
        $this->assertContains('The accounting period must have ended before filing preparation can proceed.', $issues);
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

    public function test_package_generation_rejects_ixbrl_changed_after_validation(): void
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
        Storage::disk('local')->append($relative, '<!-- changed after validation -->');

        try {
            app(AccountsPackageService::class)->build($draft->fresh());
            $this->fail('Package generation must reject an iXBRL file changed after validation.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('changed after Arelle validation', $exception->getMessage());
        }

        $this->assertNull($draft->fresh()->package_path);
        $this->assertNull($draft->fresh()->gateway_submission_number);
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

    public function test_status_polling_rejects_govtalk_error_payload_without_changing_filing_status(): void
    {
        $owner = User::factory()->create();
        config(['services.companies_house.xml' => [
            'mode' => 'test',
            'test_flag' => '1',
            'test_url' => 'https://xmlgw.companieshouse.gov.uk/v1-0/xmlgw/Gateway',
            'test_presenter_id' => '12345678901',
            'test_auth_value' => 'synthetic-test-auth',
            'allow_test_submission' => true,
            'envelope_schema' => resource_path('schemas/companies-house/Egov_ch-v2-0.xsd'),
        ]]);

        $draft = FilingDraft::create([
            'user_id' => $owner->id,
            'company_number' => '00000006',
            'company_name' => 'Example Trading Ltd',
            'imported_figures' => [],
            'calculated_figures' => [],
            'validation_errors' => [],
            'status' => 'xml_payload_prepared',
        ]);
        $submission = FilingSubmission::create([
            'filing_draft_id' => $draft->id,
            'user_id' => $owner->id,
            'mode' => 'companies_house_test',
            'status' => 'pending_review',
            'idempotency_key' => hash('sha256', 'polling-test-govtalk-error'),
            'submission_reference' => 'CH-TEST-000125',
            'gateway_transaction_id' => 'ABCDEF0123456789ABCDEF03',
            'request_metadata' => ['submission_number' => '000125', 'test_flag' => '1'],
            'submitted_at' => now(),
        ]);

        $errorResponse = '<GovTalkMessage xmlns="http://www.govtalk.gov.uk/CM/envelope">'
            .'<Body><GovTalkErrors><Error><Number>100</Number><Type>fatal</Type>'
            .'<Text>Example protocol error</Text></Error></GovTalkErrors></Body></GovTalkMessage>';
        Http::fake([
            'xmlgw.companieshouse.gov.uk/*' => Http::response($errorResponse, 200, ['Content-Type' => 'text/xml']),
        ]);

        try {
            app(CompaniesHouseStatusPollingService::class)->poll($submission, $owner);
            $this->fail('A GovTalk error response must not be treated as a filing status.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('GovTalk protocol error', $exception->getMessage());
        }

        $this->assertSame('pending_review', $submission->fresh()->status);
        $this->assertSame(0, $submission->fresh()->poll_count);
        $this->assertDatabaseMissing('filing_submission_events', [
            'filing_submission_id' => $submission->id,
        ]);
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

    public function test_extracted_ixbrl_facts_reconcile_to_snapshot_and_detect_tampering(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create(['is_accountant' => true]);
        $this->actingAs($owner);
        $draft = $this->makeReadyDraft($owner, $accountant);
        app(FilingSnapshotService::class)->create($draft);
        config(['services.companies_house.taxonomy_schema' => 'https://example.test/frs105.xsd']);

        $relative = app(IxbrlGenerationService::class)->generate($draft->fresh());
        $result = app(IxbrlFactsReconciliationService::class)->reconcile($draft->fresh());
        $this->assertTrue($result['passed'], json_encode($result));
        $this->assertGreaterThanOrEqual(36, $result['checked_facts']);

        $disk = Storage::disk('local');
        $xml = $disk->get($relative);
        $tampered = preg_replace_callback(
            '/(<ix:nonFraction\\b[^>]*>)(\\d+)(<\\/ix:nonFraction>)/',
            fn ($match) => $match[1].((int) $match[2] + 1).$match[3],
            $xml,
            1,
            $replacements
        );
        $this->assertSame(1, $replacements);
        $disk->put($relative, $tampered);

        $failed = app(IxbrlFactsReconciliationService::class)->reconcile($draft->fresh());
        $this->assertFalse($failed['passed']);
        $this->assertNotEmpty($failed['errors']);
    }
}
