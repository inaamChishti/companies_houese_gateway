<?php

namespace App\Services;

use App\Models\FilingDraft;
use Carbon\Carbon;
use Throwable;

class FilingReadinessService
{
    public const DISCLOSURE_FIELDS = [
        'previous_company_name_changed', 'jurisdiction', 'legal_form', 'comparative_period_start', 'comparative_period_end',
        'currency', 'rounding', 'trading_confirmed', 'excluded_entities_confirmed',
        'micro_eligibility_evidence', 'audit_exemption_basis', 'company_s477_confirmed', 'members_s476',
        'directors_responsibilities', 'micro_entity_provisions_confirmed', 'accountants_report_attached', 'frs105_basis', 'employees_confirmed',
        'off_balance_sheet', 'director_advances', 'director_guarantees',
        'director_guarantees_paid_or_incurred', 'director_guarantees_paid_amount', 'director_guarantees_paid_amount_previous',
        'commitments_contingencies', 'contingencies_details', 'pension_group_commitments', 'security',
        'going_concern_restating_matters', 'filing_copy_basis',
        'filing_copy_omission_statement', 'board_approval_date',
        'signing_director', 'authorised_filer', 'submission_permission',
    ];

    public function check(FilingDraft $draft): array
    {
        $issues = $draft->validation_errors ?? [];
        if (! preg_match('/^[0-9]{8}$/', (string) $draft->company_number)) {
            $issues[] = 'An eight-digit England and Wales Companies House company number is required.';
        }
        if (! filled($draft->company_name) || mb_strlen((string) $draft->company_name) < 3 || mb_strlen((string) $draft->company_name) > 160) {
            $issues[] = 'The registered company name must be between 3 and 160 characters.';
        }
        if (! $draft->period_start || ! $draft->period_end) {
            $issues[] = 'Accounting period dates are required.';
        } elseif ($draft->period_end->lt($draft->period_start)) {
            $issues[] = 'Accounting period end date must not be before its start date.';
        } elseif ($draft->period_start->diffInDays($draft->period_end) > 366) {
            $issues[] = 'Current accounting period exceeds the supported ordinary period length.';
        } elseif ($draft->period_end->isAfter(Carbon::today())) {
            $issues[] = 'The accounting period must have ended before filing preparation can proceed.';
        }
        if (filled($draft->company_auth_code) && ! preg_match('/^[A-Za-z0-9]{6}$/', (string) $draft->company_auth_code)) {
            $issues[] = 'The saved Companies House authentication code must contain exactly six alphanumeric characters.';
        }

        if (strtolower((string) $draft->company_status) !== 'active') {
            $issues[] = 'Only a confirmed active company is supported in the initial workflow.';
        }

        $disclosures = $draft->disclosures ?? [];
        if (($disclosures['previous_company_name_changed'] ?? null) === 'yes'
            && ! filled($disclosures['previous_company_name'] ?? null)) {
            $issues[] = 'Previous registered company name is required when the company name changed.';
        }
        if (($disclosures['previous_company_name_changed'] ?? null) === 'no'
            && filled($disclosures['previous_company_name'] ?? null)) {
            $issues[] = 'A previous company name was entered, but the name-change declaration is No.';
        }
        foreach (self::DISCLOSURE_FIELDS as $field) {
            if (! array_key_exists($field, $disclosures) || ! filled($disclosures[$field])) {
                $issues[] = 'Disclosure response missing: '.$field.'.';
            }
        }

        if (! empty($disclosures['comparative_period_start']) && ! empty($disclosures['comparative_period_end']) && $draft->period_start && $draft->period_end) {
            try {
                $priorStart = Carbon::parse($disclosures['comparative_period_start']);
                $priorEnd = Carbon::parse($disclosures['comparative_period_end']);
                if ($priorEnd->lt($priorStart)) {
                    $issues[] = 'Comparative period end date must not be before its start date.';
                }
                if ($priorEnd->copy()->addDay()->toDateString() !== $draft->period_start->toDateString()) {
                    $issues[] = 'Comparative period must end the day before the current period starts.';
                }
                if ($priorStart->diffInDays($priorEnd) > 366) {
                    $issues[] = 'Comparative period exceeds the supported ordinary period length.';
                }
                if ($draft->period_start->diffInDays($draft->period_end) !== $priorStart->diffInDays($priorEnd)) {
                    $issues[] = 'Current and comparative period lengths do not match; accountant review is required.';
                }
            } catch (Throwable $exception) {
                $issues[] = 'Comparative period dates are invalid.';
            }
        }

        if (! empty($disclosures['board_approval_date']) && $draft->period_end) {
            try {
                $approvalDate = Carbon::parse($disclosures['board_approval_date'])->startOfDay();
                if ($approvalDate->lt($draft->period_end->copy()->startOfDay())) {
                    $issues[] = 'Board approval date cannot be before the accounting period end.';
                }
                if ($approvalDate->gt(Carbon::today())) {
                    $issues[] = 'Board approval date cannot be in the future.';
                }
            } catch (Throwable $exception) {
                $issues[] = 'Board approval date is invalid.';
            }
        }

        foreach ([
            'currency' => 'GBP',
            'rounding' => 'nearest_pound',
            'jurisdiction' => 'England and Wales',
            'legal_form' => 'Private limited by shares',
            'trading_confirmed' => 'yes',
            'excluded_entities_confirmed' => 'yes',
            'company_s477_confirmed' => 'yes',
            'members_s476' => 'yes',
            'directors_responsibilities' => 'yes',
            'micro_entity_provisions_confirmed' => 'yes',
            'employees_confirmed' => 'yes',
            'submission_permission' => 'yes',
        ] as $field => $expected) {
            if (($disclosures[$field] ?? null) !== $expected) {
                $issues[] = 'Initial-scope confirmation is not satisfied: '.$field.'.';
            }
        }

        if (($disclosures['filing_copy_basis'] ?? null) !== 'full') {
            $issues[] = 'Only the full filing copy is in the initial implementation scope; abbreviated filing requires review.';
        }

        foreach (['director_guarantees_paid_amount', 'director_guarantees_paid_amount_previous'] as $amountField) {
            $guaranteeAmount = $disclosures[$amountField] ?? null;
            if ((! is_string($guaranteeAmount) && ! is_int($guaranteeAmount)) || ! preg_match('/^\\d{1,12}$/', (string) $guaranteeAmount)) {
                $issues[] = 'Director guarantee amounts paid or incurred must be non-negative whole GBP amounts for both years; enter 0 if nil.';
                break;
            }
        }

        $employees = data_get($draft->imported_figures, 'average_employees', []);
        foreach (['current_year', 'previous_year'] as $period) {
            if (! isset($employees[$period]) || ! is_numeric($employees[$period]) || (int) $employees[$period] < 0 || (string) (int) $employees[$period] !== (string) $employees[$period]) {
                $issues[] = 'Average employees must be a non-negative whole number for '.$period.'.';
            }
        }

        $eligibility = app(MicroEntityEligibilityService::class)->evaluate($draft);
        if ($eligibility['both_years_fail']) {
            $issues[] = 'The uploaded figures fail at least two of the three micro-entity size tests in both years. This filing is outside the supported micro-entity scope.';
        } elseif ($eligibility['review_required'] && ! filled($draft->accountant_review_notes)) {
            $issues[] = 'Micro-entity size or period tests require a documented accountant review note before approval.';
        }

        if (($draft->accountant_review_status ?? 'pending') !== 'approved') {
            $issues[] = 'Accountant review has not been approved by a separately assigned reviewer.';
        }

        return array_values(array_unique($issues));
    }
}
