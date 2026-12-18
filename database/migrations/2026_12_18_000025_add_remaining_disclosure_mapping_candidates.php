<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $core = 'http://xbrl.frc.org.uk/fr/2026-01-01/core';
        $direp = 'http://xbrl.frc.org.uk/reports/2026-01-01/direp';
        $version = 'FRC-2026-v1.0.0';
        $candidates = [
            [
                'disclosure_director_advances',
                'Directors advances and credits: terms, rate and conditions',
                'Notes to the accounts',
                'direp:GeneralDescriptionAdvancesCreditsToDirectorsIncludingTermsInterestRates',
                $direp,
                'duration',
                'pure',
                'text',
            ],
            [
                'disclosure_commitments',
                'Financial commitments including pension, group and participating-interest commitments and related security detail',
                'Notes to the accounts',
                'core:DescriptionFinancialCommitmentsOtherThanCapitalCommitments',
                $core,
                'duration',
                'pure',
                'text',
            ],
            [
                'disclosure_contingencies',
                'Contingent liabilities and related financial effect',
                'Notes to the accounts',
                'core:GeneralDescriptionContingentLiabilitiesIncludingFinancialEffectUncertaintiesPossibleReimbursement',
                $core,
                'duration',
                'pure',
                'text',
            ],
            [
                'disclosure_director_guarantees_paid_amount',
                'Amount paid or liability incurred in fulfilling directors guarantees',
                'Notes to the accounts',
                'direp:AmountPaidLiabilityIncurredInFulfillingGuaranteesDirectors',
                $direp,
                'duration',
                'GBP',
                'numeric',
            ],
        ];

        foreach ($candidates as [$field, $label, $statement, $qname, $namespace, $context, $unit, $factType]) {
            DB::table('taxonomy_mappings')->updateOrInsert(
                ['field_code' => $field],
                [
                    'label' => $label,
                    'statement' => $statement,
                    'context_type' => $context,
                    'unit' => $unit,
                    'fact_type' => $factType,
                    'qname' => $qname,
                    'namespace' => $namespace,
                    'dimensions' => null,
                    'requires_dimension' => false,
                    'sign_rule' => 'positive',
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
            'disclosure_director_advances',
            'disclosure_commitments',
            'disclosure_contingencies',
            'disclosure_director_guarantees_paid_amount',
        ])->delete();
    }
};
