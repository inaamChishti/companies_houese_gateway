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
        $drafts = FilingDraft::where('user_id', auth()->id())->latest()->get();

        return view('filings.import', compact('drafts'));
    }

    public function template()
    {
        $csv = "field,current_year,previous_year\r\n";
        foreach (AccountsCsvImportService::FIELDS as $field) {
            $csv .= $field.",,\r\n";
        }

        return Response::make($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename=companies-house-accounts-template.csv',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, AccountsCsvImportService $importer)
    {
        $validated = $request->validate([
            'company_number' => ['required', 'string', 'regex:/^[A-Za-z0-9]{2,8}$/'],
            'company_name' => ['required', 'string', 'max:255'],
            'company_status' => ['nullable', 'string', 'max:100'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'accounts_csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $result = $importer->parse($request->file('accounts_csv')->getRealPath());
        $errors = $result['errors'];

        $draft = FilingDraft::create([
            'user_id' => auth()->id(),
            'company_number' => strtoupper($validated['company_number']),
            'company_name' => $validated['company_name'],
            'company_status' => $validated['company_status'] ?? null,
            'period_start' => $validated['period_start'],
            'period_end' => $validated['period_end'],
            'imported_figures' => $result['figures'],
            'calculated_figures' => $result['calculated'],
            'validation_errors' => $errors,
            'status' => $errors ? 'import_errors' : 'draft',
            'source_filename' => $request->file('accounts_csv')->getClientOriginalName(),
        ]);

        $message = $errors
            ? 'CSV imported with validation issues. Review draft #'.$draft->id.'.'
            : 'CSV imported and preliminary financial checks passed for draft #'.$draft->id.'. Accountant approval is still required.';

        return redirect()->route('filings.import')->with($errors ? 'import_warning' : 'status', $message);
    }
}
