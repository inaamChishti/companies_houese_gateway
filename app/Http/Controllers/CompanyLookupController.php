<?php

namespace App\Http\Controllers;

use App\Models\GatewaySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class CompanyLookupController extends Controller
{
    public function index()
    {
        return view('companies.lookup');
    }

    public function search(Request $request)
    {
        $data = $request->validate(['company_number' => ['required', 'string', 'regex:/^[A-Za-z0-9]{2,8}$/']]);
        $settings = GatewaySetting::firstOrCreate(['id' => 1]);
        if (! $settings->companies_house_api_key) {
            return back()->withInput()->withErrors(['company_number' => 'Admin must configure the Companies House API key in Admin → API & Gateway Settings first.']);
        }
        try {
            $response = Http::withBasicAuth($settings->companies_house_api_key, '')->acceptJson()->timeout(15)->get('https://api.company-information.service.gov.uk/company/'.strtoupper($data['company_number']));
            if ($response->status() === 404) {
                return back()->withInput()->withErrors(['company_number' => 'No company was found for that company number.']);
            }
            if (! $response->successful()) {
                return back()->withInput()->withErrors(['company_number' => 'Companies House API returned HTTP '.$response->status().'.']);
            }
            $company = $response->json();

            return view('companies.lookup', compact('company'));
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['company_number' => 'Companies House API is currently unavailable. Please try again.']);
        }
    }
}
