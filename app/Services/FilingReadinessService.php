<?php

namespace App\Services;

use App\Models\FilingDraft;
use Carbon\Carbon;
use Throwable;

class FilingReadinessService
{
    public const DISCLOSURE_FIELDS = [
        'jurisdiction', 'legal_form', 'comparative_period_start', 'comparative_period_end',
        'currency', 'rounding', 'trading_confirmed', 'excluded_entities_confirmed',
        'micro_eligibility_evidence', 'audit_exemption_basis', 'members_s476',
        'directors_responsibilities', 'frs105_basis', 'employees_confirmed',
        'off_balance_sheet', 'director_advances', 'director_guarantees',
        'commitments_contingencies', 'pension_group_commitments', 'security',
        'going_concern_restating_matters', 'filing_copy_basis', 'board_approval_date',
        'signing_director', 'authorised_filer', 'submission_permission',
    ];

    public function check(FilingDraft $draft): array
    {
        $issues = $draft->validation_errors ?? [];
        if (! $draft->period_start || ! $draft->period_end) {
            $issues[] = 'Accounting period dates are required.';
        } elseif ($draft->period_start->diffInDays($draft->period_end) > 366) {
            $issues[] = 'Current accounting period exceeds the supported ordinary period length.';
        }

        if (strtolower((string) $draft->company_status) !== 'active') {
            $issues[] = 'Only a confirmed active company is supported in the initial workflow.';
        }

        $disclosures = $draft->disclosures ?? [];
        foreach (self::DISCLOSURE_FIELDS as $field) {
            if (! array_key_exists($field, $disclosures) || $disclosures[$field] === '' || $disclosures[$field] === null) {
                $issues[] = 'Disclosure response missing: '.$field.'.';
            }
        }

        if (! empty($disclosures['comparative_period_start']) && ! empty($disclosures['comparative_period_end']) && $draft->period_start && $draft->period_end) {
            try {
                $priorStart = Carbon::parse($disclosures['comparative_period_start']);
                $priorEnd = Carbon::parse($disclosures['comparative_period_end']);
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
                if (Carbon::parse($disclosures['board_approval_date'])->lt($draft->period_end)) {
                    $issues[] = 'Board approval date cannot be before the accounting period end.';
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
            'members_s476' => 'yes',
            'directors_responsibilities' => 'yes',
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
