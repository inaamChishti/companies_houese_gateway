<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_mappings', function (Blueprint $table) {
            $table->string('fact_type')->default('numeric')->after('unit');
        });

        DB::table('taxonomy_mappings')
            ->whereIn('field_code', ['company_name', 'company_number', 'disclosure_off_balance_sheet', 'disclosure_going_concern_restating_matters', 'disclosure_director_guarantees'])
            ->update(['fact_type' => 'text']);

        $business = 'http://xbrl.frc.org.uk/cd/2026-01-01/business';
        $core = 'http://xbrl.frc.org.uk/fr/2026-01-01/core';
        $director = 'http://xbrl.frc.org.uk/reports/2026-01-01/direp';
        $version = 'FRC-2026-v1.0.0';

        $candidates = [
            ['metadata_balance_sheet_date', 'Balance sheet date', 'Entity information', 'bus:BalanceSheetDate', $business, 'instant', 'date'],
            ['metadata_approval_date', 'Date authorised for issue', 'Entity information', 'core:DateAuthorisationFinancialStatementsForIssue', $core, 'instant', 'date'],
            ['metadata_director_signing', 'Director signing financial statements marker', 'Entity information', 'core:DirectorSigningFinancialStatements', $core, 'duration', 'empty'],
            ['metadata_company_dormant', 'Company dormant / non-dormant indicator', 'Entity information', 'bus:EntityDormantTruefalse', $business, 'duration', 'boolean'],
            ['metadata_period_start', 'Start date for period covered by report', 'Entity information', 'bus:StartDateForPeriodCoveredByReport', $business, 'instant', 'date'],
            ['metadata_period_end', 'End date for period covered by report', 'Entity information', 'bus:EndDateForPeriodCoveredByReport', $business, 'instant', 'date'],
            ['statement_section_477', 'Section 477 audit exemption statement', 'Balance sheet statements', 'direp:StatementThatCompanyEntitledToExemptionFromAuditUnderSection477CompaniesAct2006RelatingToSmallCompanies', $director, 'duration', 'text'],
            ['statement_s476_audit', 'Members have not required an audit under section 476', 'Balance sheet statements', 'direp:StatementThatMembersHaveNotRequiredCompanyToObtainAnAudit', $director, 'duration', 'text'],
            ['statement_directors_responsibilities', 'Directors responsibility statement', 'Balance sheet statements', 'direp:StatementThatDirectorsAcknowledgeTheirResponsibilitiesUnderCompaniesAct', $director, 'duration', 'text'],
            ['statement_micro_entity_provisions', 'Prepared in accordance with micro-entity provisions', 'Balance sheet statements', 'direp:StatementThatAccountsHaveBeenPreparedInAccordanceWithProvisionsSmallCompaniesRegime', $director, 'duration', 'text'],
        ];

        foreach ($candidates as [$field, $label, $statement, $qname, $namespace, $context, $factType]) {
            DB::table('taxonomy_mappings')->updateOrInsert(
                ['field_code' => $field],
                [
                    'label' => $label,
                    'statement' => $statement,
                    'context_type' => $context,
                    'unit' => 'pure',
                    'fact_type' => $factType,
                    'qname' => $qname,
                    'namespace' => $namespace,
                    'dimensions' => null,
                    'sign_rule' => 'as_reported',
                    'status' => 'PENDING',
                    'taxonomy_version' => $version,
                    'verified_by' => null,
                    'verified_at' => null,
                    'verification_notes' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')->whereIn('field_code', [
            'metadata_balance_sheet_date', 'metadata_approval_date', 'metadata_director_signing',
            'metadata_company_dormant', 'metadata_period_start', 'metadata_period_end',
            'statement_section_477', 'statement_s476_audit',
            'statement_directors_responsibilities', 'statement_micro_entity_provisions',
        ])->delete();

        Schema::table('taxonomy_mappings', function (Blueprint $table) {
            $table->dropColumn('fact_type');
        });
    }
};
