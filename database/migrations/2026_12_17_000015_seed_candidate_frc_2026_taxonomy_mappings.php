<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $core = 'http://xbrl.frc.org.uk/fr/2026-01-01/core';
        $business = 'http://xbrl.frc.org.uk/cd/2026-01-01/business';
        $version = 'FRC-2026-v1.0.0';

        $candidates = [
            'called_up_share_capital_not_paid' => ['core:CalledUpShareCapitalNotPaidNotExpressedAsCurrentAsset', $core, 'instant', 'GBP', null],
            'fixed_assets' => ['core:FixedAssets', $core, 'instant', 'GBP', null],
            'current_assets' => ['core:CurrentAssets', $core, 'instant', 'GBP', null],
            'prepayments_accrued_income' => ['core:PrepaymentsAccruedIncomeNotExpressedWithinCurrentAssetSubtotal', $core, 'instant', 'GBP', null],
            'creditors_due_within_one_year' => ['core:Creditors', $core, 'instant', 'GBP', [['dimension' => 'core:FinancialInstrumentCurrentNon-currentDimension', 'member' => 'core:WithinOneYear']]],
            'creditors_due_after_one_year' => ['core:Creditors', $core, 'instant', 'GBP', [['dimension' => 'core:FinancialInstrumentCurrentNon-currentDimension', 'member' => 'core:AfterOneYear']]],
            'provisions' => ['core:ProvisionsForLiabilitiesBalanceSheetSubtotal', $core, 'instant', 'GBP', null],
            'accruals_deferred_income' => ['core:AccruedLiabilitiesDeferredIncome', $core, 'instant', 'GBP', null],
            'capital_and_reserves' => ['core:Equity', $core, 'instant', 'GBP', null],
            'turnover' => ['core:TurnoverRevenue', $core, 'duration', 'GBP', null],
            'other_income' => ['core:OtherOperatingIncomeFormat2', $core, 'duration', 'GBP', null],
            'raw_materials_consumables' => ['core:RawMaterialsConsumablesUsed', $core, 'duration', 'GBP', null],
            'staff_costs' => ['core:StaffCostsEmployeeBenefitsExpense', $core, 'duration', 'GBP', null],
            'depreciation_writeoffs' => ['core:DepreciationAmortisationImpairmentExpense', $core, 'duration', 'GBP', null],
            'other_charges' => ['core:OtherOperatingExpensesFormat2', $core, 'duration', 'GBP', null],
            'tax' => ['core:IncomeTaxExpenseCredit', $core, 'duration', 'GBP', null],
            'average_employees' => ['core:AverageNumberEmployeesDuringPeriod', $core, 'duration', 'pure', null],
            'net_current_assets' => ['core:NetCurrentAssetsLiabilities', $core, 'instant', 'GBP', null],
            'total_assets_less_current_liabilities' => ['core:TotalAssetsLessCurrentLiabilities', $core, 'instant', 'GBP', null],
            'net_assets' => ['core:NetAssetsLiabilities', $core, 'instant', 'GBP', null],
            'profit_loss' => ['core:ProfitLoss', $core, 'duration', 'GBP', null],
        ];

        foreach ($candidates as $field => [$qname, $namespace, $context, $unit, $dimensions]) {
            DB::table('taxonomy_mappings')->where('field_code', $field)->update([
                'qname' => $qname,
                'namespace' => $namespace,
                'context_type' => $context,
                'unit' => $unit,
                'dimensions' => $dimensions ? json_encode($dimensions) : null,
                'sign_rule' => 'as_reported',
                'taxonomy_version' => $version,
                'status' => 'PENDING',
                'verified_by' => null,
                'verified_at' => null,
                'updated_at' => now(),
            ]);
        }

        DB::table('taxonomy_mappings')->updateOrInsert(
            ['field_code' => 'company_name'],
            [
                'label' => 'Entity current legal or registered name',
                'label' => 'Entity current legal or registered name',
                'statement' => 'Entity information',
                'context_type' => 'duration',
                'unit' => 'pure',
                'qname' => 'bus:EntityCurrentLegalOrRegisteredName',
                'namespace' => $business,
                'dimensions' => null,
                'sign_rule' => 'as_reported',
                'status' => 'PENDING',
                'taxonomy_version' => $version,
                'verified_by' => null,
                'verified_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        DB::table('taxonomy_mappings')->updateOrInsert(
            ['field_code' => 'company_number'],
            [
                'label' => 'UK Companies House registered number',
                'statement' => 'Entity information',
                'context_type' => 'duration',
                'unit' => 'pure',
                'qname' => 'bus:UKCompaniesHouseRegisteredNumber',
                'namespace' => $business,
                'dimensions' => null,
                'sign_rule' => 'as_reported',
                'status' => 'PENDING',
                'taxonomy_version' => $version,
                'verified_by' => null,
                'verified_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        DB::table('taxonomy_mappings')->whereIn('field_code', ['company_name', 'company_number'])->update([
            'qname' => null,
            'namespace' => null,
            'dimensions' => null,
            'sign_rule' => 'as_reported',
            'taxonomy_version' => null,
            'status' => 'PENDING',
            'verified_by' => null,
            'verified_at' => null,
            'updated_at' => now(),
        ]);
        DB::table('taxonomy_mappings')->whereIn('field_code', [
            'called_up_share_capital_not_paid', 'fixed_assets', 'current_assets', 'prepayments_accrued_income',
            'creditors_due_within_one_year', 'creditors_due_after_one_year', 'provisions', 'accruals_deferred_income',
            'capital_and_reserves', 'turnover', 'other_income', 'raw_materials_consumables', 'staff_costs',
            'depreciation_writeoffs', 'other_charges', 'tax', 'average_employees', 'net_current_assets',
            'total_assets_less_current_liabilities', 'net_assets', 'profit_loss',
        ])->update([
            'qname' => null,
            'namespace' => null,
            'dimensions' => null,
            'sign_rule' => null,
            'taxonomy_version' => null,
            'status' => 'PENDING',
            'verified_by' => null,
            'verified_at' => null,
            'updated_at' => now(),
        ]);
    }
};
