<x-app-layout>
<div class="module-header"><div><span class="section-kicker">FILING WORKSPACE</span><h1 class="page-title">CSV accounts import</h1><p class="page-subtitle">Import the proposed two-year micro-entity accounts CSV into a private filing draft.</p></div><a class="module-button secondary" href="{{ route('filings.template') }}">Download CSV template</a></div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if(session('import_warning'))<div class="module-alert warning">{{ session('import_warning') }}</div>@endif
@if($errors->any())<div class="module-alert error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="module-card"><form method="POST" action="{{ route('filings.import.store') }}" enctype="multipart/form-data" class="import-form">@csrf
<div class="settings-grid">
<div><label>Company number</label><input class="module-input" name="company_number" value="{{ old('company_number') }}" required></div>
<div><label>Company name</label><input class="module-input" name="company_name" value="{{ old('company_name') }}" required></div>
<div><label>Company status</label><input class="module-input" name="company_status" value="{{ old('company_status') }}" placeholder="e.g. active"></div>
<div><label>Accounting period start</label><input class="module-input" type="date" name="period_start" value="{{ old('period_start') }}" required></div>
<div><label>Accounting period end</label><input class="module-input" type="date" name="period_end" value="{{ old('period_end') }}" required></div>
<div><label>Accounts CSV file</label><input class="module-input file-input" type="file" name="accounts_csv" accept=".csv,text/csv" required></div>
</div>
<div class="module-warning">CSV contract version 0.1 is proposed for development and has not yet received accountant approval. Upload both current-year and previous-year figures for all 17 listed fields. Blank values are missing, not zero. A successful preliminary check does not confirm statutory compliance or filing eligibility.</div>
<div class="module-actions"><button class="module-button" type="submit">Import to draft</button></div></form></div>
<div class="module-card draft-list" id="drafts"><div class="module-section-title"><div><h2>Your filing drafts</h2><p>Imported CSV data and preliminary financial validation results.</p></div></div>
@if($drafts->isEmpty())<div class="empty-module">No filing drafts have been imported yet.</div>@else<div class="table-wrap"><table class="module-table"><thead><tr><th>Draft</th><th>Company</th><th>Period end</th><th>Status</th><th>Validation</th><th>Created</th><th></th></tr></thead><tbody>@foreach($drafts as $draft)<tr><td>#{{ $draft->id }}</td><td><strong>{{ $draft->company_name }}</strong><small>{{ $draft->company_number }}</small></td><td>{{ $draft->period_end?->format('d M Y') ?? '—' }}</td><td><span class="draft-status">{{ str_replace('_',' ',strtoupper($draft->status)) }}</span></td><td>{{ count($draft->validation_errors ?? []) }} issue(s)</td><td>{{ $draft->created_at->format('d M Y H:i') }}</td><td><a class="table-link" href="{{ route('filings.show',$draft) }}">Preview</a></td></tr>@endforeach</tbody></table></div>@endif</div>
</x-app-layout>
