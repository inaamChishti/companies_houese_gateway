<x-app-layout>
<div class="module-header">
    <div>
        <span class="section-kicker">AUTHORISATION</span>
        <h1 class="page-title">Accountant review queue</h1>
        <p class="page-subtitle">Review filing drafts with saved statutory disclosures before director approval.</p>
    </div>
</div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if($drafts->isEmpty())
    <div class="module-card"><div class="empty-module">No filing drafts are currently waiting for accountant review.</div></div>
@else
    <div class="module-card draft-list">
        <div class="table-wrap">
            <table class="module-table">
                <thead><tr><th>Draft</th><th>Company</th><th>Company number</th><th>Period</th><th>Owner</th><th>Review status</th><th>Action</th></tr></thead>
                <tbody>
                @foreach($drafts as $draft)
                    <tr>
                        <td>#{{ $draft->id }}</td>
                        <td><strong>{{ $draft->company_name }}</strong></td>
                        <td>{{ $draft->company_number }}</td>
                        <td>{{ $draft->period_start?->format('d M Y') ?? 'Not set' }} – {{ $draft->period_end?->format('d M Y') ?? 'Not set' }}</td>
                        <td>{{ $draft->user?->name ?? 'Unknown' }}</td>
                        <td>{{ strtoupper($draft->accountant_review_status ?? 'pending') }}</td>
                        <td><a class="module-button secondary" href="{{ route('filings.show', $draft) }}">Review draft</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
</x-app-layout>
