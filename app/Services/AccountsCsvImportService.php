<?php

namespace App\Services;

class AccountsCsvImportService
{
    public const FIELDS = [
        'called_up_share_capital_not_paid',
        'fixed_assets',
        'current_assets',
        'prepayments_accrued_income',
        'creditors_due_within_one_year',
        'creditors_due_after_one_year',
        'provisions',
        'accruals_deferred_income',
        'capital_and_reserves',
        'turnover',
        'other_income',
        'raw_materials_consumables',
        'staff_costs',
        'depreciation_writeoffs',
        'other_charges',
        'tax',
        'average_employees',
    ];

    public function parse(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return ['figures' => [], 'calculated' => [], 'errors' => ['Unable to read the uploaded CSV.']];
        }
        $size = filesize($path);
        if ($size === false || $size === 0 || $size > 2 * 1024 * 1024) {
            return ['figures' => [], 'calculated' => [], 'errors' => ['CSV file must be non-empty and no larger than 2 MB.']];
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            return ['figures' => [], 'calculated' => [], 'errors' => ['Unable to read the uploaded CSV.']];
        }

        $header = fgetcsv($handle);
        if ($header && isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        }

        if ($header !== ['field', 'current_year', 'previous_year']) {
            fclose($handle);

            return ['figures' => [], 'calculated' => [], 'errors' => ['CSV header must be exactly: field,current_year,previous_year']];
        }

        $figures = [];
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line > count(self::FIELDS) + 1) {
                $errors[] = 'CSV contains more rows than the 17 supported account fields.';
                break;
            }
            if ($row === [null] || $row === []) {
                continue;
            }
            if (count($row) !== 3) {
                $errors[] = "Row {$line}: expected exactly 3 columns.";

                continue;
            }

            [$field, $current, $previous] = array_map(static fn ($value) => trim((string) $value), $row);
            if ($field === '' || ! in_array($field, self::FIELDS, true)) {
                $errors[] = "Row {$line}: unknown or blank field identifier.";

                continue;
            }
            if (array_key_exists($field, $figures)) {
                $errors[] = "Row {$line}: duplicate field {$field}.";

                continue;
            }

            $values = [];
            foreach (['current_year' => $current, 'previous_year' => $previous] as $period => $amount) {
                if ($amount === '') {
                    $errors[] = "Row {$line}: {$field} is missing {$period}; blank values are not treated as zero.";
                    $values[$period] = null;

                    continue;
                }

                $pattern = $field === 'capital_and_reserves' ? '/^-?\d{1,12}$/' : '/^\d{1,12}$/';
                if (! preg_match($pattern, $amount)) {
                    $errors[] = "Row {$line}: {$field} {$period} must be a whole GBP amount without commas, currency symbols, decimals or formulas.";
                    $values[$period] = null;

                    continue;
                }
                $values[$period] = (int) $amount;
            }
            $figures[$field] = $values;
        }
        fclose($handle);

        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $figures)) {
                $errors[] = "Required field {$field} is missing.";
            }
        }

        $calculated = [];
        if ($errors === []) {
            foreach (['current_year', 'previous_year'] as $period) {
                $value = static fn (string $field): int => $figures[$field][$period];
                $netCurrentAssets = $value('current_assets') + $value('prepayments_accrued_income') - $value('creditors_due_within_one_year');
                $totalAssetsLessCurrentLiabilities = $value('called_up_share_capital_not_paid') + $value('fixed_assets') + $netCurrentAssets;
                $netAssets = $totalAssetsLessCurrentLiabilities - $value('creditors_due_after_one_year') - $value('provisions') - $value('accruals_deferred_income');
                $profitLoss = $value('turnover') + $value('other_income') - $value('raw_materials_consumables') - $value('staff_costs') - $value('depreciation_writeoffs') - $value('other_charges') - $value('tax');

                $calculated[$period] = [
                    'net_current_assets' => $netCurrentAssets,
                    'total_assets_less_current_liabilities' => $totalAssetsLessCurrentLiabilities,
                    'net_assets' => $netAssets,
                    'profit_loss' => $profitLoss,
                ];

                if ($netAssets !== $value('capital_and_reserves')) {
                    $errors[] = ucfirst(str_replace('_', ' ', $period))." balance sheet does not balance: calculated net assets (£{$netAssets}) do not equal capital and reserves (£".$value('capital_and_reserves').').';
                }
            }
        }

        return ['figures' => $figures, 'calculated' => $calculated, 'errors' => $errors];
    }
}
