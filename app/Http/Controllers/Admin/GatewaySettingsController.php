<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewaySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class GatewaySettingsController extends Controller
{
    public function edit()
    {
        $settings = GatewaySetting::query()->firstOrCreate([]);

        return view('admin.gateway-settings', compact('settings'));
    }

    public function update(Request $request)
    {
        $data = $request->validate(['companies_house_api_key' => ['nullable', 'string', 'max:500'], 'gateway_mode' => ['required', 'in:test,live'], 'sender_id' => ['nullable', 'string', 'max:100'], 'presenter_id' => ['nullable', 'string', 'max:100'], 'presenter_authentication_code' => ['nullable', 'string', 'max:500'], 'accounts_taxonomy_version' => ['nullable', 'string', 'max:100'], 'supported_filing_variant' => ['nullable', 'string', 'max:150']]);
        $settings = GatewaySetting::query()->firstOrCreate([]);
        foreach (['companies_house_api_key', 'presenter_authentication_code'] as $secret) {
            unset($data[$secret]);
            if ($request->filled($secret)) {
                $data[$secret] = $request->input($secret);
            } if ($request->boolean('clear_'.$secret)) {
                $data[$secret] = null;
            }
        }
        $settings->fill($data)->save();

        return back()->with('status', 'Gateway settings saved. Secret values are encrypted at rest.');
    }

    public function testApi()
    {
        $settings = GatewaySetting::query()->firstOrCreate([]);
        if (! $settings->companies_house_api_key) {
            return back()->withErrors(['api_test' => 'Companies House API key is not configured.']);
        }
        try {
            $response = Http::withBasicAuth($settings->companies_house_api_key, '')->acceptJson()->timeout(15)->get('https://api.company-information.service.gov.uk/company/00000006');
            if ($response->successful()) {
                return back()->with('status', 'Companies House API connection successful.');
            }

            return back()->withErrors(['api_test' => 'Companies House API returned HTTP '.$response->status().'. Check the key and API access.']);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['api_test' => 'Could not reach Companies House API. Check server connectivity and try again.']);
        }
    }
}
