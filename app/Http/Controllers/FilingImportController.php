<?php

namespace App\Http\Controllers;

use App\Models\FilingDraft;
use App\Services\AccountsCsvImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class FilingImportController extends Controller
{
    public function index()
    {
        $drafts = FilingDraft::where('user_id', auth()->id())->withCount(['submissions', 'snapshots'])->latest()->get();

        $hasStagedCsv = is_string(session('filing_import_staged_csv')) && is_file(session('filing_import_staged_csv'));

        return view('filings.import', compact('drafts', 'hasStagedCsv'));
    }

    public function template()
    {
        // Illustrative figures only: users must replace these with verified company accounts data.
        $sample = [
            'called_up_share_capital_not_paid' => [0, 0],
            'fixed_assets' => [10000, 8000],
            'current_assets' => [25000, 20000],
            'prepayments_accrued_income' => [500, 300],
            'creditors_due_within_one_year' => [8000, 6000],
            'creditors_due_after_one_year' => [5000, 4000],
            'provisions' => [0, 0],
            'accruals_deferred_income' => [500, 300],
            'capital_and_reserves' => [22000, 18000],
            'turnover' => [90000, 80000],
            'other_income' => [0, 0],
            'raw_materials_consumables' => [20000, 18000],
            'staff_costs' => [40000, 35000],
            'depreciation_writeoffs' => [3000, 2000],
            'other_charges' => [22000, 20000],
            'tax' => [1000, 1000],
            'average_employees' => [2, 2],
        ];

        $csv = "field,current_year,previous_year\r\n";
        foreach (AccountsCsvImportService::FIELDS as $field) {
            [$current, $previous] = $sample[$field];
            $csv .= "{$field},{$current},{$previous}\r\n";
        }

        return Response::make($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename=companies-house-accounts-template-sample-data.csv',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, AccountsCsvImportService $importer)
    {
        $sessionKey = 'filing_import_staged_csv';
        $stagedPath = $request->session()->get($sessionKey);
        $uploadedFile = $request->file('accounts_csv');

        // Keep the uploaded CSV in private storage so a metadata/validation error
        // does not force the user to reselect it on the next attempt.
        if ($uploadedFile) {
            $fileCheck = validator(
                ['accounts_csv' => $uploadedFile],
                ['accounts_csv' => ['required', 'file', 'mimes:csv,txt', 'extensions:csv', 'max:2048']],
                [
                    'accounts_csv.mimes' => 'Upload a CSV file using the downloaded template.',
                    'accounts_csv.max' => 'The CSV file must not be larger than 2 MB.',
                ]
            );

            if (! $fileCheck->fails()) {
                $directory = storage_path('app/private/import-staging');
                if (! is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }

                // Replace only this session's previous staged file.
                if ($stagedPath && is_file($stagedPath)) {
                    @unlink($stagedPath);
                }

                $storedName = bin2hex(random_bytes(24)).'.csv';
                $uploadedFile->move($directory, $storedName);
                $stagedPath = $directory.DIRECTORY_SEPARATOR.$storedName;
                $request->session()->put($sessionKey, $stagedPath);
            }
        }

        $validator = validator($request->all(), [
            'company_number' => ['required', 'string', 'regex:/^[0-9]{8}$/'],
            'company_name' => ['required', 'string', 'min:3', 'max:160'],
            'company_status' => ['nullable', 'string', 'max:100'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ], [
            'company_number.regex' => 'Enter an 8-digit England and Wales Companies House number, for example 01234567. Do not include spaces.',
            'company_number.required' => 'Enter the Companies House company number.',
            'company_name.required' => 'Enter the registered company name.',
            'period_start.required' => 'Select the accounting period start date.',
            'period_end.required' => 'Select the accounting period end date.',
            'period_end.after_or_equal' => 'The accounting period end date must be on or after the start date.',
        ]);

        if ($uploadedFile && $fileCheck->fails()) {
            foreach ($fileCheck->errors()->all() as $message) {
                $validator->errors()->add('accounts_csv', $message);
            }
        } elseif (! $stagedPath || ! is_file($stagedPath)) {
            $validator->errors()->add('accounts_csv', 'Choose the completed accounts CSV file. Your other form entries will be retained.');
        }

        if ($validator->fails()) {
            return redirect()->route('filings.import')->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();
        $result = $importer->parse($stagedPath);
        $errors = $result['errors'];

        $draft = FilingDraft::create([
            'user_id' => auth()->id(),
            'organization_id' => auth()->user()->organization_id,
            'company_number' => strtoupper($validated['company_number']),
            'company_name' => $validated['company_name'],
            'company_status' => $validated['company_status'] ?? null,
            'period_start' => $validated['period_start'],
            'period_end' => $validated['period_end'],
            'imported_figures' => $result['figures'],
            'calculated_figures' => $result['calculated'],
            'validation_errors' => $errors,
            'status' => $errors ? 'import_errors' : 'draft',
            'source_filename' => substr(preg_replace('/[^A-Za-z0-9._-]/', '_', basename($uploadedFile?->getClientOriginalName() ?? 'retained-upload.csv')), 0, 120),
        ]);

        if ($stagedPath && is_file($stagedPath)) {
            @unlink($stagedPath);
        }
        $request->session()->forget($sessionKey);

        $message = $errors
            ? 'CSV imported with validation issues. Review draft #'.$draft->id.'.'
            : 'CSV imported and preliminary financial checks passed for draft #'.$draft->id.'. Accountant approval is still required.';

        return redirect()->route('filings.import')->with($errors ? 'import_warning' : 'status', $message);
    }
}
