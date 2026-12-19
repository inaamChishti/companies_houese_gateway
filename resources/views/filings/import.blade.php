<x-app-layout>
<div class="module-header">
    <div>
        <span class="section-kicker">FILING WORKSPACE</span>
        <h1 class="page-title">CSV accounts import</h1>
        <p class="page-subtitle">Import the proposed two-year micro-entity accounts CSV into a private filing draft.</p>
    </div>
    <a class="module-button secondary" href="{{ route('filings.template') }}">Download CSV with sample data</a>
</div>

@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if(session('import_warning'))<div class="module-alert warning">{{ session('import_warning') }}</div>@endif
@if($errors->any())
    <div class="module-alert error">
        @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
    </div>
@endif

<div class="module-card">
    <form method="POST" action="{{ route('filings.import.store') }}" enctype="multipart/form-data" class="import-form">
        @csrf
        <div class="settings-grid">
            <div>
                <label for="company_number">Company number <span aria-hidden="true">*</span></label>
                <input id="company_number" class="module-input" name="company_number" type="text"
                    value="{{ old('company_number') }}" placeholder="e.g. 01234567"
                    pattern="[0-9]{8}" minlength="8" maxlength="8" title="Enter exactly 8 digits, with no spaces."
                    autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                <small>Exactly 8 digits for an England and Wales private company. Example: 01234567.</small>
            </div>
            <div>
                <label for="company_name">Company name <span aria-hidden="true">*</span></label>
                <input id="company_name" class="module-input" name="company_name" type="text"
                    value="{{ old('company_name') }}" placeholder="e.g. Example Trading Ltd"
                    minlength="3" maxlength="160" autocomplete="organization" required>
                <small>Enter the registered company name.</small>
            </div>
            <div>
                <label for="company_status">Company status</label>
                <input id="company_status" class="module-input" name="company_status" type="text"
                    value="{{ old('company_status') }}" placeholder="e.g. active"
                    maxlength="100" autocomplete="off">
                <small>Use the Companies House status, usually active. Optional for this draft import.</small>
            </div>
            <div>
                <label for="period_start">Accounting period start <span aria-hidden="true">*</span></label>
                <input id="period_start" class="module-input" type="date" name="period_start"
                    value="{{ old('period_start') }}" required>
                <small>Select the start date. Stored format: YYYY-MM-DD.</small>
            </div>
            <div>
                <label for="period_end">Accounting period end <span aria-hidden="true">*</span></label>
                <input id="period_end" class="module-input" type="date" name="period_end"
                    value="{{ old('period_end') }}" required>
                <small>Select the end date. It must be on or after the start date.</small>
            </div>
            <div>
                <label for="accounts_csv">Accounts CSV file <span aria-hidden="true">*</span></label>
                <input id="accounts_csv" class="module-input file-input" type="file" name="accounts_csv"
                    accept=".csv,text/csv">
                <small>Download the pre-filled sample CSV, then replace its illustrative figures with your company's actual accounts data. CSV only, maximum 2 MB.</small>
                @if($hasStagedCsv)
                    <small class="staged-upload-note">A CSV upload is safely retained for this session. You can correct the other fields and submit again without selecting the file again. Selecting a new CSV will replace the retained upload.</small>
                @endif
            </div>
        </div>
        <div class="module-warning">
            CSV contract version 0.1 is proposed for development and has not yet received accountant approval.
            Upload both current-year and previous-year figures for all 17 listed fields. Blank values are missing,
            not zero. A successful preliminary check does not confirm statutory compliance or filing eligibility.
        </div>
        <div class="module-actions"><button class="module-button" type="submit">Import to draft</button></div>
    </form>
</div>

<div class="module-card draft-list" id="drafts">
    <div class="module-section-title">
        <div><h2>Your filing drafts</h2><p>Imported CSV data and preliminary financial validation results.</p></div>
    </div>
    @if($drafts->isEmpty())
        <div class="empty-module">No filing drafts have been imported yet.</div>
    @else
        <div class="table-wrap">
            <table class="module-table">
                <thead><tr><th>Draft</th><th>Company</th><th>Period end</th><th>Status</th><th>Validation</th><th>Created</th><th></th></tr></thead>
                <tbody>
                    @foreach($drafts as $draft)
                        <tr>
                            <td>#{{ $draft->id }}</td>
                            <td><strong>{{ $draft->company_name }}</strong><small>{{ $draft->company_number }}</small></td>
                            <td>{{ $draft->period_end?->format('d M Y') ?? '—' }}</td>
                            <td><span class="draft-status">{{ str_replace('_',' ',strtoupper($draft->status)) }}</span></td>
                            <td>{{ count($draft->validation_errors ?? []) }} issue(s)</td>
                            <td>{{ $draft->created_at->format('d M Y H:i') }}</td>
                            <td class="draft-actions">
                                <div class="draft-action-group">
                                    <a class="draft-icon-action preview-action" href="{{ route('filings.show',$draft) }}" title="Preview draft #{{ $draft->id }}" aria-label="Preview draft #{{ $draft->id }}">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </a>
                                    @if(!$draft->approved_snapshot && $draft->snapshots_count === 0 && $draft->submissions_count === 0)
                                        <form method="POST" action="{{ route('filings.destroy', $draft) }}" onsubmit="return confirm('Delete filing draft #{{ $draft->id }}? This action cannot be undone.');" class="inline-form">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="draft-icon-action delete-action" title="Delete draft #{{ $draft->id }}" aria-label="Delete draft #{{ $draft->id }}">
                                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/></svg>
                                            </button>
                                        </form>
                                    @else
                                        <span class="draft-protected" title="Approved or submitted drafts cannot be deleted">Protected</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
</x-app-layout>
