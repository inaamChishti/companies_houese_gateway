<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $core = 'http://xbrl.frc.org.uk/fr/2026-01-01/core';
        $director = 'http://xbrl.frc.org.uk/reports/2026-01-01/direp';
        $version = 'FRC-2026-v1.0.0';
        $candidates = [
            ['off_balance_sheet', 'Off-balance-sheet arrangements', 'core:GeneralDescriptionAnyOff-balanceSheetArrangementsIncludingNaturePurposeFinancialImpactOnEntity', $core],
            ['going_concern_restating_matters', 'Going concern and critical estimates narrative', 'core:GoingConcernCriticalEstimatesJudgements', $core],
            ['director_guarantees', 'General description of guarantees and their terms, directors', 'direp:GeneralDescriptionGuaranteesTheirTermsDirectors', $director],
        ];

        foreach ($candidates as [$field, $label, $qname, $namespace]) {
            DB::table('taxonomy_mappings')->updateOrInsert(
                ['field_code' => 'disclosure_'.$field],
                [
                    'label' => $label,
                    'statement' => 'Narrative disclosures',
                    'context_type' => 'duration',
                    'unit' => 'pure',
                    'qname' => $qname,
                    'namespace' => $namespace,
                    'dimensions' => null,
                    'sign_rule' => 'as_reported',
                    'status' => 'PENDING',
                    'taxonomy_version' => $version,
                    'verified_by' => null,
                    'verified_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')->whereIn('field_code', [
            'disclosure_off_balance_sheet',
            'disclosure_going_concern_restating_matters',
            'disclosure_director_guarantees',
        ])->delete();
    }
};
