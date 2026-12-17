<x-app-layout>
<div class="module-header"><div><span class="section-kicker">FILING DRAFT #{{ $draft->id }}</span><h1 class="page-title">Accounts figures preview</h1><p class="page-subtitle">Review imported values and preliminary balance-sheet and profit/loss calculations.</p></div><div class="module-actions"><a class="module-button secondary" href="{{ route('filings.edit',$draft) }}">Edit draft</a><a class="module-button secondary" href="{{ route('filings.import') }}">Back to drafts</a></div></div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
<div class="module-card">
<div class="result-top"><div><span class="section-kicker">COMPANY</span><h2>{{ $draft->company_name }}</h2><p class="page-subtitle">{{ $draft->company_number }} · {{ $draft->company_status ?? 'Status not supplied' }}</p></div><span class="draft-status">{{ str_replace('_',' ',strtoupper($draft->status)) }}</span></div>
<div class="result-grid"><div><small>Accounting period start</small><strong>{{ $draft->period_start?->format('d M Y') ?? 'Not supplied' }}</strong></div><div><small>Accounting period end</small><strong>{{ $draft->period_end?->format('d M Y') ?? 'Not supplied' }}</strong></div><div><small>Imported file</small><strong>{{ $draft->source_filename ?? '—' }}</strong></div></div>
<div class="module-section-title gateway-section"><div><h2>Imported figures</h2><p>Values are whole GBP amounts. Blank values are not converted to zero.</p></div></div>
<div class="table-wrap"><table class="module-table"><thead><tr><th>Field code</th><th>Current year (£)</th><th>Previous year (£)</th></tr></thead><tbody>@foreach($draft->imported_figures as $code=>$values)<tr><td><strong>{{ $code }}</strong></td><td>{{ $values['current_year'] ?? 'Missing' }}</td><td>{{ $values['previous_year'] ?? 'Missing' }}</td></tr>@endforeach</tbody></table></div>
@if(!empty($draft->calculated_figures))
<div class="module-section-title gateway-section"><div><h2>Calculated totals</h2><p>Calculated independently for each reporting year using the proposed Developer Pack formulas.</p></div></div>
<div class="table-wrap"><table class="module-table"><thead><tr><th>Calculated item</th><th>Current year (£)</th><th>Previous year (£)</th></tr></thead><tbody>
@foreach(['net_current_assets'=>'Net current assets','total_assets_less_current_liabilities'=>'Total assets less current liabilities','net_assets'=>'Net assets','profit_loss'=>'Profit / (loss)'] as $key=>$label)
<tr><td><strong>{{ $label }}</strong></td><td>{{ isset($draft->calculated_figures['current_year'][$key]) ? number_format($draft->calculated_figures['current_year'][$key]) : '—' }}</td><td>{{ isset($draft->calculated_figures['previous_year'][$key]) ? number_format($draft->calculated_figures['previous_year'][$key]) : '—' }}</td></tr>
@endforeach
</tbody></table></div>
@endif
<div class="module-section-title gateway-section"><div><h2>Preliminary validation</h2><p>These checks implement the proposed CSV contract and arithmetic checks only.</p></div></div>
@if(count($draft->validation_errors ?? []))<div class="module-alert warning">@foreach($draft->validation_errors as $error)<div>{{ $error }}</div>@endforeach</div>@else<div class="module-alert success">CSV structure, required fields and balance-sheet arithmetic checks passed for both years.</div>@endif
<div class="module-warning">This is not accountant approval or confirmation of statutory compliance. Eligibility, disclosures, final accounting treatment, taxonomy mappings and Companies House filing requirements remain subject to verification. Approval, iXBRL generation and gateway submission remain disabled.</div>
</div>
<div class="module-card draft-list"><div class="module-section-title"><div><h2>Change history</h2><p>Recorded edits are append-only entries. This is an audit trail of application changes, not an approved filing snapshot.</p></div></div>
@if($changes->isEmpty())<div class="empty-module">No edits have been recorded yet.</div>@else
<div class="table-wrap"><table class="module-table"><thead><tr><th>Change</th><th>Changed by</th><th>Time</th><th>Validation after change</th></tr></thead><tbody>
@foreach($changes as $change)<tr><td><strong>{{ strtoupper($change->action) }}</strong></td><td>{{ $change->user?->name ?? 'Deleted user' }}</td><td>{{ $change->created_at?->format('d M Y H:i:s') }}</td><td>{{ count($change->after_data['validation_errors'] ?? []) }} issue(s)</td></tr>@endforeach
</tbody></table></div>@endif
</div>
</x-app-layout>
