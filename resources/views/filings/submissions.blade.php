<x-app-layout>
<div class="module-header"><div><span class="section-kicker">FILING DRAFT #{{ $draft->id }}</span><h1 class="page-title">Submission tracking</h1><p class="page-subtitle">Local simulator only. No Companies House transmission is performed.</p></div><div class="module-actions"><a class="module-button secondary" href="{{ route('filings.show',$draft) }}">Back to draft</a></div></div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="module-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="module-card"><h2>Simulator state</h2><p>Draft status: <strong>{{ $draft->status }}</strong></p><p>Package hash: {{ $draft->package_hash ?? 'Not prepared' }}</p>
@if($draft->package_hash)
<form method="POST" action="{{ route('filings.simulate-submit',$draft) }}">@csrf<button class="module-button" type="submit">Create simulated submission</button></form>
@endif
</div>
<div class="module-card"><h2>Submission history</h2>
@if($submissions->isEmpty())<p>No submission attempts recorded.</p>@else
<div class="table-wrap"><table class="module-table"><thead><tr><th>Reference</th><th>Mode</th><th>Status</th><th>Polls</th><th>Created</th><th>Action</th></tr></thead><tbody>
@foreach($submissions as $submission)<tr><td>{{ $submission->submission_reference }}</td><td>{{ $submission->mode }}</td><td>{{ $submission->status }}</td><td>{{ $submission->poll_count }}</td><td>{{ $submission->created_at->format('d M Y H:i') }}</td><td>@if(in_array($submission->status,['simulated_pending','simulated_processing']))<form method="POST" action="{{ route('filings.simulate-poll',[$draft,$submission]) }}">@csrf<button class="module-button secondary" type="submit">Poll simulator</button></form>@else—@endif</td></tr>@endforeach
</tbody></table></div>
@endif
<div class="module-warning">“Simulated complete” is a synthetic local result. It is not a Companies House acceptance, acknowledgement, transaction ID or filing history.</div>
</div></x-app-layout>
