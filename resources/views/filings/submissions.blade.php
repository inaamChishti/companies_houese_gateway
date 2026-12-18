<x-app-layout>
<div class="module-header">
    <div><span class="section-kicker">FILING WORKSPACE</span><h1 class="page-title">Submission history</h1><p class="page-subtitle">Append-only filing attempts, acknowledgements, status changes and rejection details.</p></div>
    <a class="module-button secondary" href="{{ route('dashboard') }}">Back to overview</a>
</div>
@if($submissions->isEmpty())
    <div class="module-card"><div class="empty-module">No submission history is available in this workspace.</div></div>
@else
    <div class="module-card">
        <div class="table-wrap"><table class="module-table">
            <thead><tr><th>Company / draft</th><th>Reference</th><th>Mode</th><th>Status</th><th>Submitted</th><th>Last update</th><th>Open</th></tr></thead>
            <tbody>
            @foreach($submissions as $submission)
                <tr>
                    <td><strong>{{ $submission->draft?->company_name ?? 'Draft unavailable' }}</strong><div class="page-subtitle">Draft #{{ $submission->filing_draft_id }}</div></td>
                    <td>{{ $submission->submission_reference }}</td>
                    <td>{{ strtoupper($submission->mode) }}</td>
                    <td><strong>{{ strtoupper(str_replace('_',' ',$submission->status)) }}</strong>
                        @if($submission->failure_reason)<div class="page-subtitle">{{ $submission->failure_reason }}</div>@endif
                        @if(data_get($submission->response_metadata,'rejections'))
                            @foreach(data_get($submission->response_metadata,'rejections') as $rejection)
                                <div class="page-subtitle">{{ $rejection['code'] ?? 'Rejection' }} — {{ $rejection['description'] ?? '' }}</div>
                            @endforeach
                        @endif
                    </td>
                    <td>{{ $submission->submitted_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td>{{ $submission->updated_at?->format('d M Y H:i') }}</td>
                    <td>@if($submission->draft)<a class="workflow-action" href="{{ route('filings.show',$submission->draft) }}">Open draft →</a>@endif</td>
                </tr>
                @foreach($submission->events as $event)
                    <tr><td colspan="7"><small>{{ $event->created_at?->format('d M Y H:i:s') }} · {{ $event->from_status ?? 'created' }} → {{ $event->to_status }} · {{ $event->message }}</small></td></tr>
                @endforeach
            @endforeach
            </tbody>
        </table></div>
        <div class="module-actions">{{ $submissions->links() }}</div>
    </div>
@endif
</x-app-layout>
