<x-app-layout>
<div class="module-header"><div><span class="section-kicker">FILING DRAFT #{{ $draft->id }}</span><h1 class="page-title">Accounts filing workflow</h1><p class="page-subtitle">Draft preparation, review, approval and Companies House test submission workflow.</p></div><div class="module-actions"><a class="module-button secondary" href="{{ route('filings.preview',$draft) }}">Preview full accounts / filing copy</a>@if(!$draft->approved_snapshot)<a class="module-button secondary" href="{{ route('filings.edit',$draft) }}">Edit figures</a>@endif<a class="module-button secondary" href="{{ route('filings.import') }}">All drafts</a></div></div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="module-alert error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="module-card">
<div class="result-top"><div><span class="section-kicker">COMPANY</span><h2>{{ $draft->company_name }}</h2><p class="page-subtitle">{{ $draft->company_number }} · {{ $draft->company_status ?? 'Status not supplied' }}</p></div><span class="draft-status">{{ str_replace('_',' ',strtoupper($draft->status)) }}</span></div>
<div class="result-grid"><div><small>Period start</small><strong>{{ $draft->period_start?->format('d M Y') ?? '—' }}</strong></div><div><small>Period end</small><strong>{{ $draft->period_end?->format('d M Y') ?? '—' }}</strong></div><div><small>Source CSV</small><strong>{{ $draft->source_filename ?? '—' }}</strong></div></div>
<div class="module-section-title gateway-section"><div><h2>1. Imported figures</h2><p>Whole GBP values; missing values remain missing.</p></div></div>
<div class="table-wrap"><table class="module-table"><thead><tr><th>Field code</th><th>Current year (£)</th><th>Previous year (£)</th></tr></thead><tbody>@foreach($draft->imported_figures ?? [] as $code=>$values)<tr><td><strong>{{ $code }}</strong></td><td>{{ $values['current_year'] ?? 'Missing' }}</td><td>{{ $values['previous_year'] ?? 'Missing' }}</td></tr>@endforeach</tbody></table></div>
@if(!empty($draft->calculated_figures))
<div class="module-section-title gateway-section"><div><h2>Calculated totals</h2><p>Preliminary calculations from the proposed CSV contract.</p></div></div>
<div class="table-wrap"><table class="module-table"><thead><tr><th>Calculated item</th><th>Current year (£)</th><th>Previous year (£)</th></tr></thead><tbody>
@foreach(['net_current_assets'=>'Net current assets','total_assets_less_current_liabilities'=>'Total assets less current liabilities','net_assets'=>'Net assets','profit_loss'=>'Profit / (loss)'] as $key=>$label)
<tr><td><strong>{{ $label }}</strong></td><td>{{ isset($draft->calculated_figures['current_year'][$key]) ? number_format($draft->calculated_figures['current_year'][$key]) : '—' }}</td><td>{{ isset($draft->calculated_figures['previous_year'][$key]) ? number_format($draft->calculated_figures['previous_year'][$key]) : '—' }}</td></tr>
@endforeach
</tbody></table></div>@endif
@if(count($draft->validation_errors ?? []))<div class="module-alert warning">@foreach($draft->validation_errors as $error)<div>{{ $error }}</div>@endforeach</div>@else<div class="module-alert success">CSV structure and preliminary arithmetic checks passed.</div>@endif
<div class="module-section-title gateway-section"><div><h2>Micro-entity size screening</h2><p>Automated screen using the period-specific statutory thresholds. It does not replace checking all legal exclusions or the two-year qualification rules.</p></div></div>
<div class="result-grid">
@foreach($eligibility['periods'] as $period=>$screen)
<div><small>{{ str_replace('_',' ',ucfirst($period)) }}</small>
@if(!$screen['complete'])<strong>Incomplete</strong>
@else
<strong>{{ $screen['met'] }} of 3 tests met &middot; {{ $screen['eligible'] ? 'Size tests met' : 'Size tests not met' }}</strong>
<div class="page-subtitle">Turnover: &pound;{{ number_format($screen['checks']['turnover']['value']) }} / &pound;{{ number_format($screen['checks']['turnover']['limit']) }} &middot; Assets: &pound;{{ number_format($screen['checks']['assets']['value']) }} / &pound;{{ number_format($screen['checks']['assets']['limit']) }} &middot; Employees: {{ $screen['checks']['employees']['value'] }} / {{ $screen['checks']['employees']['limit'] }}</div>
@endif</div>
@endforeach
</div>
@if($eligibility['both_years_fail'])<div class="module-alert error">Both years fail at least two of the three micro-entity size tests. The filing is blocked as outside the supported scope.</div>
@elseif($eligibility['review_required'])<div class="module-alert warning">Accountant review note required: one or both years do not pass the full two-year size screen, or a period is not a standard 365/366-day year. The reviewer must assess the statutory transition rules.</div>
@elseif($eligibility['both_years_eligible'])<div class="module-alert success">Both current and comparative years pass the three-condition micro-entity size screen. Other statutory exclusions still require confirmation.</div>@endif
<div class="module-section-title gateway-section"><div><h2>2. Statutory disclosures</h2><p>Responses must reflect the company's actual circumstances.</p></div><a class="module-button secondary" href="{{ route('filings.disclosures',$draft) }}">Open disclosure form</a></div>
<div class="result-grid"><div><small>Disclosure status</small><strong>{{ $draft->disclosures ? 'Saved' : 'Not completed' }}</strong></div><div><small>Accountant review</small><strong>{{ strtoupper($draft->accountant_review_status ?? 'pending') }}</strong></div><div><small>Director approval</small><strong>{{ $draft->director_approved_at ? 'Recorded' : 'Pending' }}</strong></div></div>
@if(auth()->user()->is_accountant && !$draft->approved_snapshot)
<form method="POST" action="{{ route('filings.accountant-review',$draft) }}" class="module-card">@csrf
<h3>Accountant review</h3><p>Only the separately assigned accountant reviewer role can record this decision.</p>
<label>Decision</label><select class="module-input" name="decision"><option value="approved" @selected($draft->accountant_review_status === 'approved')>Approved</option><option value="changes_required" @selected($draft->accountant_review_status === 'changes_required')>Changes required</option></select>
<label>Review notes</label><textarea class="module-input" name="notes">{{ $draft->accountant_review_notes }}</textarea>
<div class="module-actions"><button class="module-button" type="submit">Record accountant review</button></div>
</form>@endif
@if(!$draft->approved_snapshot && $draft->accountant_review_status==='approved' && $draft->disclosures)
<form method="POST" action="{{ route('filings.director-approval',$draft) }}" class="module-card">@csrf
<h3>Director approval</h3><p>Sign in using the named signing director's account. The account name must match the director entered in disclosures.</p>
<label>Confirm signing director name</label><input class="module-input" name="director_name_confirmation" value="{{ auth()->user()->name }}" required>
<label><input type="checkbox" name="confirm" value="1" required> I confirm these accounts and disclosures are approved for filing and the statements are accurate to the best of my knowledge.</label>
<div class="module-actions"><button class="module-button" type="submit">Record director approval</button></div>
</form>@endif
@if($readinessIssues)
<div class="module-alert warning"><strong>Approval readiness issues</strong>@foreach($readinessIssues as $issue)<div>{{ $issue }}</div>@endforeach</div>
@endif
<div class="module-section-title gateway-section"><div><h2>3. Approved snapshot and SHA-256</h2><p>Snapshot freezes source figures, disclosures and approval evidence.</p></div></div>
@if($draft->approved_snapshot)
<div class="module-alert {{ $snapshotIntegrity ? 'success' : 'error' }}">Snapshot v{{ $draft->snapshot_version }} · SHA-256: <code>{{ $draft->snapshot_hash }}</code> · Integrity: {{ $snapshotIntegrity ? 'verified' : 'FAILED' }}</div>
@elseif($draft->director_approved_at)
<form method="POST" action="{{ route('filings.snapshot',$draft) }}">@csrf<button class="module-button" type="submit">Create immutable snapshot</button></form>
@else<p>Snapshot remains blocked until accountant review and director approval pass.</p>@endif
<div class="module-section-title gateway-section"><div><h2>4. Taxonomy and iXBRL</h2><p>{{ $mappingReadiness['approved'] }} / {{ $mappingReadiness['total'] }} mapping rows approved. Unverified mappings block generation.</p></div></div>
@if(auth()->user()->is_admin || auth()->user()->is_accountant)<a class="module-button secondary" href="{{ route('admin.taxonomy-mappings.index') }}">Manage taxonomy mappings</a>@endif
@if($draft->approved_snapshot && $snapshotIntegrity)
<div class="module-actions">
<form method="POST" action="{{ route('filings.ixbrl',$draft) }}">@csrf<button class="module-button" type="submit">Generate iXBRL</button></form>
@if($draft->ixbrl_path)<form method="POST" action="{{ route('filings.ixbrl.validate',$draft) }}">@csrf<button class="module-button secondary" type="submit">Run Arelle validation</button></form>@endif
</div>
@if($draft->ixbrl_validation)<div class="module-alert {{ data_get($draft->ixbrl_validation,'passed') ? 'success' : 'warning' }}">Arelle: {{ data_get($draft->ixbrl_validation,'engine') }} · {{ data_get($draft->ixbrl_validation,'passed') ? 'Passed' : 'Not passed' }}<pre>{{ data_get($draft->ixbrl_validation,'output',implode(' ',data_get($draft->ixbrl_validation,'errors',[]))) }}</pre></div>@endif
@endif
<div class="module-section-title gateway-section"><div><h2>5. GovTalk XML envelope and Companies House test gateway</h2><p>Test-only transmission. GatewayTest=1 and PackageReference=0012 are enforced; no production filing route is available.</p></div></div>
@if($draft->ixbrl_path && data_get($draft->ixbrl_validation,'passed'))
<div class="module-actions"><form method="POST" action="{{ route('filings.package',$draft) }}">@csrf<button class="module-button" type="submit">Build test-mode GovTalk envelope</button></form>
@if($draft->package_path)<div class="module-alert warning">Test package prepared locally. Gateway transmission is disabled for this project task; no test submission will be sent.</div><form method="POST" action="{{ route('filings.simulated-submit',$draft) }}">@csrf<button class="module-button secondary" type="submit">Create simulated submission (local only)</button></form>@endif</div>
@endif
@if($submissions->isNotEmpty())
<div class="table-wrap"><table class="module-table"><thead><tr><th>Reference</th><th>Mode</th><th>Status</th><th>Polls</th><th>Updated</th><th>Action</th></tr></thead><tbody>
@foreach($submissions as $submission)<tr><td>{{ $submission->submission_reference }}</td><td>{{ strtoupper($submission->mode) }}</td><td>{{ strtoupper($submission->status) }} @if($submission->mode==='companies_house_test')<div class="page-subtitle">{{ data_get($submission->response_metadata,'status_code',data_get($submission->response_metadata,'qualifier')) }} · HTTP {{ data_get($submission->response_metadata,'last_poll_http_status',data_get($submission->response_metadata,'http_status','—')) }} @if(data_get($submission->response_metadata,'rejections'))<div>{{ collect(data_get($submission->response_metadata,'rejections'))->pluck('description')->filter()->implode('; ') }}</div>@endif</div>@endif</td><td>{{ $submission->poll_count }}</td><td>{{ $submission->updated_at?->format('d M Y H:i') }}</td><td>@if($submission->mode==='simulated' && !in_array($submission->status,['accepted','rejected','failed']))<form method="POST" action="{{ route('filings.submissions.poll',[$draft,$submission]) }}">@csrf<button class="module-button secondary" type="submit">Poll simulation</button></form>@elseif($submission->mode==='companies_house_test' && in_array($submission->status,['pending_review','unknown','submitting']))<form method="POST" action="{{ route('filings.companies-house-status.poll',[$draft,$submission]) }}">@csrf<button class="module-button secondary" type="submit">Refresh Companies House status</button></form>@endif @if($submission->status==='rejected')<form method="POST" action="{{ route('filings.corrections.store',[$draft,$submission]) }}">@csrf<button class="module-button secondary" type="submit">Create correction draft</button></form>@endif</td></tr>@foreach($submission->events as $event)<tr><td colspan="6">{{ $event->created_at?->format('d M Y H:i:s') }} · {{ $event->from_status ?? 'created' }} → {{ $event->to_status }} · {{ $event->message }}</td></tr>@endforeach @endforeach
</tbody></table></div>
@endif
<div class="result-grid"><div><small>Gateway submission number</small><strong>{{ $draft->gateway_submission_number ?? "Not prepared" }}</strong></div><div><small>Gateway transaction ID</small><strong>{{ $draft->gateway_transaction_id ?? "Not prepared" }}</strong></div><div><small>XML package SHA-256</small><strong>{{ $draft->package_hash ? substr($draft->package_hash,0,16)."?" : "Not prepared" }}</strong></div></div><div class="module-warning">The complete GovTalk envelope and FormSubmission body are validated against the local XSDs before transmission. A test-gateway acknowledgement or pending status is not production acceptance; test attachments may remain pending for manual Companies House review.</div>
</div>
<div class="module-card draft-list"><div class="module-section-title"><div><h2>Change history</h2><p>Application-level append-only audit entries.</p></div></div>
@if($changes->isEmpty())<div class="empty-module">No edits recorded.</div>@else<div class="table-wrap"><table class="module-table"><thead><tr><th>Action</th><th>User</th><th>Time</th></tr></thead><tbody>@foreach($changes as $change)<tr><td>{{ strtoupper($change->action) }}</td><td>{{ $change->user?->name ?? 'Deleted user' }}</td><td>{{ $change->created_at?->format('d M Y H:i:s') }}</td></tr>@endforeach</tbody></table></div>@endif
</div>
</x-app-layout>
