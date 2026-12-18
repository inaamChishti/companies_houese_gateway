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
            $table->boolean('requires_dimension')->default(false)->after('dimensions');
        });

        $business = 'http://xbrl.frc.org.uk/cd/2026-01-01/business';
        $version = 'FRC-2026-v1.0.0';
        $candidates = [
            [
                'metadata_trading_status',
                'Company trading status (default trading member; no explicit dimension)',
                'Entity information',
                'bus:EntityTradingStatus',
                'duration',
                'empty',
                null,
                false,
            ],
            [
                'metadata_accounts_status',
                'Accounts status: audit-exempt status',
                'Entity information',
                'bus:AccountsStatusAuditedOrUnaudited',
                'duration',
                'empty',
                null,
                true,
            ],
            [
                'metadata_accounts_type',
                'Accounts type: full accounts',
                'Entity information',
                'bus:AccountsType',
                'duration',
                'empty',
                [['dimension' => 'bus:AccountsTypeDimension', 'member' => 'bus:FullAccounts', 'context_element' => 'segment']],
                true,
            ],
            [
                'metadata_accounting_standards',
                'Accounting standards applied: FRS 105 micro-entities',
                'Entity information',
                'bus:AccountingStandardsApplied',
                'duration',
                'empty',
                [['dimension' => 'bus:AccountingStandardsDimension', 'member' => 'bus:Micro-entities', 'context_element' => 'segment']],
                true,
            ],
        ];

        foreach ($candidates as [$field, $label, $statement, $qname, $context, $factType, $dimensions, $requiresDimension]) {
            DB::table('taxonomy_mappings')->updateOrInsert(
                ['field_code' => $field],
                [
                    'label' => $label,
                    'statement' => $statement,
                    'context_type' => $context,
                    'unit' => 'pure',
                    'fact_type' => $factType,
                    'qname' => $qname,
                    'namespace' => $business,
                    'dimensions' => $dimensions ? json_encode($dimensions) : null,
                    'requires_dimension' => $requiresDimension,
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
            'metadata_trading_status',
            'metadata_accounts_status',
            'metadata_accounts_type',
            'metadata_accounting_standards',
        ])->delete();

        Schema::table('taxonomy_mappings', function (Blueprint $table) {
            $table->dropColumn('requires_dimension');
        });
    }
};
