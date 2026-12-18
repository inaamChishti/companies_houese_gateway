<?php

namespace App\Services;

use App\Models\FilingDraft;

class AccountsPreviewService
{
    private const FIGURE_LABELS = [
        'called_up_share_capital_not_paid' => 'Called up share capital not paid',
        'fixed_assets' => 'Fixed assets',
        'current_assets' => 'Current assets',
        'prepayments_accrued_income' => 'Prepayments and accrued income',
        'creditors_due_within_one_year' => 'Creditors due within one year',
        'creditors_due_after_one_year' => 'Creditors due after more than one year',
        'provisions' => 'Provisions',
        'accruals_deferred_income' => 'Accruals and deferred income',
        'capital_and_reserves' => 'Capital and reserves',
        'turnover' => 'Turnover',
        'other_income' => 'Other income',
        'raw_materials_consumables' => 'Raw materials and consumables',
        'staff_costs' => 'Staff costs',
        'depreciation_writeoffs' => 'Depreciation and other amounts written off',
        'other_charges' => 'Other charges',
        'tax' => 'Tax',
        'average_employees' => 'Average number of employees',
    ];

    public function build(FilingDraft $draft): array
    {
        $snapshot = $draft->approved_snapshot;
        $company = data_get($snapshot, 'company', [
            'name' => $draft->company_name,
            'number' => $draft->company_number,
            'status' => $draft->company_status,
        ]);
        $period = data_get($snapshot, 'period', [
            'start' => $draft->period_start?->toDateString(),
            'end' => $draft->period_end?->toDateString(),
        ]);
        $figures = data_get($snapshot, 'figures', $draft->imported_figures ?? []);
        $calculated = data_get($snapshot, 'calculated', $draft->calculated_figures ?? []);
        $disclosures = data_get($snapshot, 'disclosures', $draft->disclosures ?? []);
        $rows = [];

        foreach (self::FIGURE_LABELS as $field => $label) {
            $current = data_get($figures, $field.'.current_year');
            $previous = data_get($figures, $field.'.previous_year');
            if ($current === null && $previous === null) {
                continue;
            }
            $rows[] = [
                'field' => $field,
                'label' => $label,
                'current' => $current,
                'previous' => $previous,
                'employees' => $field === 'average_employees',
            ];
        }

        $totals = [];
        foreach ([
            'net_current_assets' => 'Net current assets',
            'total_assets_less_current_liabilities' => 'Total assets less current liabilities',
            'net_assets' => 'Net assets',
            'profit_loss' => 'Profit / (loss)',
        ] as $field => $label) {
            $totals[] = [
                'field' => $field,
                'label' => $label,
                'current' => data_get($calculated, 'current_year.'.$field),
                'previous' => data_get($calculated, 'previous_year.'.$field),
            ];
        }

        $notes = [];
        foreach ([
            'off_balance_sheet' => 'Off-balance-sheet arrangements',
            'director_advances' => 'Director advances and credit',
            'director_guarantees' => 'Directors’ guarantees',
            'director_guarantees_paid_or_incurred' => 'Amounts paid or incurred under directors’ guarantees — details',
            'commitments_contingencies' => 'Financial commitments',
            'contingencies_details' => 'Contingent liabilities',
            'pension_group_commitments' => 'Pension, group and participating-interest commitments',
            'security' => 'Security given',
            'going_concern_restating_matters' => 'Going concern, exceptional matters and restatements',
        ] as $key => $label) {
            $value = trim((string) ($disclosures[$key] ?? ''));
            if ($value !== '') {
                $notes[] = ['label' => $label, 'value' => $value];
            }
        }
        if (isset($disclosures['director_guarantees_paid_amount'], $disclosures['director_guarantees_paid_amount_previous'])) {
            $notes[] = [
                'label' => 'Amounts paid or liabilities incurred fulfilling directors’ guarantees',
                'value' => 'Current year: £'.number_format((int) $disclosures['director_guarantees_paid_amount']).'; comparative year: £'.number_format((int) $disclosures['director_guarantees_paid_amount_previous']),
            ];
        }

        $comparative = [
            'start' => $disclosures['comparative_period_start'] ?? null,
            'end' => $disclosures['comparative_period_end'] ?? null,
        ];
        $statutoryStatements = [];
        $yearEnd = $period['end'] ? \Carbon\Carbon::parse($period['end'])->format('j F Y') : null;
        if (($disclosures['company_s477_confirmed'] ?? null) === 'yes' && $yearEnd) {
            $statutoryStatements[] = 'For the year ending '.$yearEnd.' the company was entitled to exemption under section 477 of the Companies Act 2006 relating to small companies.';
        }
        if (($disclosures['members_s476'] ?? null) === 'yes') {
            $statutoryStatements[] = 'The members have not required the company to obtain an audit in accordance with section 476 of the Companies Act 2006.';
        }
        if (($disclosures['directors_responsibilities'] ?? null) === 'yes') {
            $statutoryStatements[] = 'The directors acknowledge their responsibilities for complying with the requirements of the Companies Act 2006 with respect to accounting records and the preparation of accounts.';
        }
        if (($disclosures['micro_entity_provisions_confirmed'] ?? null) === 'yes') {
            $statutoryStatements[] = 'These accounts have been prepared in accordance with the micro-entity provisions.';
        }

        $fullAccounts = [
            'title' => 'Members’ full accounts',
            'includes_income_statement' => true,
            'description' => 'Complete internal accounts presentation, including the income statement and statutory notes.',
        ];
        $filingCopy = [
            'title' => 'Companies House filing copy',
            'includes_income_statement' => true,
            'description' => 'The current Phase 1 filing configuration is full accounts. No income-statement omission or abridgement is applied.',
        ];

        return compact('company', 'period', 'comparative', 'rows', 'totals', 'notes', 'statutoryStatements', 'disclosures', 'fullAccounts', 'filingCopy');
    }
}
