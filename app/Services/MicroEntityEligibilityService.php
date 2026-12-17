<?php

namespace App\Services;

use App\Models\FilingDraft;
use Carbon\Carbon;

class MicroEntityEligibilityService
{
    private const EFFECTIVE_DATE = '2025-04-06';

    public function evaluate(FilingDraft $draft): array
    {
        $disclosures = $draft->disclosures ?? [];
        $currentStart = $draft->period_start ? Carbon::parse($draft->period_start) : null;
        $periods = [
            'current_year' => ['start' => $currentStart, 'end' => $draft->period_end ? Carbon::parse($draft->period_end) : null],
            'previous_year' => [
                'start' => filled($disclosures['comparative_period_start'] ?? null) ? Carbon::parse($disclosures['comparative_period_start']) : null,
                'end' => filled($disclosures['comparative_period_end'] ?? null) ? Carbon::parse($disclosures['comparative_period_end']) : null,
            ],
        ];

        // Transitional rules apply the new thresholds when assessing a financial
        // year beginning on/after 6 April 2025, including its comparative year.
        $newThresholdsApply = $currentStart && $currentStart->gte(Carbon::parse(self::EFFECTIVE_DATE));
        $baseThresholds = $newThresholdsApply
            ? ['turnover' => 1000000, 'assets' => 500000, 'employees' => 10]
            : ['turnover' => 632000, 'assets' => 316000, 'employees' => 10];

        $figures = $draft->imported_figures ?? [];
        $results = [];
        foreach ($periods as $period => $dates) {
            if (! $dates['start'] || ! $dates['end']) {
                $results[$period] = ['complete' => false, 'eligible' => false, 'met' => 0, 'checks' => []];

                continue;
            }

            $start = $dates['start'];
            $end = $dates['end'];
            $days = $start->diffInDays($end) + 1;
            $annual = in_array($days, [365, 366], true);
            $turnoverLimit = $annual
                ? $baseThresholds['turnover']
                : (int) floor($baseThresholds['turnover'] * ($days / 365));

            $turnover = (int) data_get($figures, 'turnover.'.$period, 0);
            $assets = (int) data_get($figures, 'called_up_share_capital_not_paid.'.$period, 0)
                + (int) data_get($figures, 'fixed_assets.'.$period, 0)
                + (int) data_get($figures, 'current_assets.'.$period, 0)
                + (int) data_get($figures, 'prepayments_accrued_income.'.$period, 0);
            $employees = (int) data_get($figures, 'average_employees.'.$period, 0);
            $checks = [
                'turnover' => ['value' => $turnover, 'limit' => $turnoverLimit, 'met' => $turnover <= $turnoverLimit],
                'assets' => ['value' => $assets, 'limit' => $baseThresholds['assets'], 'met' => $assets <= $baseThresholds['assets']],
                'employees' => ['value' => $employees, 'limit' => $baseThresholds['employees'], 'met' => $employees <= $baseThresholds['employees']],
            ];
            $met = count(array_filter($checks, fn ($check) => $check['met']));

            $results[$period] = [
                'complete' => true,
                'eligible' => $met >= 2,
                'met' => $met,
                'checks' => $checks,
                'threshold_version' => $newThresholdsApply ? 'from_2025_04_06_transitional' : 'before_2025_04_06',
                'period_days' => $days,
                'annual_period' => $annual,
            ];
        }

        $current = $results['current_year'];
        $previous = $results['previous_year'];
        $bothComplete = $current['complete'] && $previous['complete'];
        $annual = $bothComplete && $current['annual_period'] && $previous['annual_period'];

        // For a subsequent financial year, a change in size qualification
        // takes effect only after the condition changes in two consecutive years.
        $currentYearQualifies = $bothComplete && $previous['eligible'];
        $bothFail = $bothComplete && ! $current['eligible'] && ! $previous['eligible'];

        return [
            'periods' => $results,
            'both_years_eligible' => $bothComplete && $current['eligible'] && $previous['eligible'],
            'current_year_qualifies' => $currentYearQualifies,
            'both_years_fail' => $bothFail,
            'review_required' => ! $bothComplete || ! $annual || (! $previous['eligible'] && $current['eligible']),
            'annual_periods' => $annual,
            'thresholds' => $baseThresholds,
        ];
    }
}
