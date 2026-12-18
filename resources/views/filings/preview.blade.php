<x-app-layout>
<div class="module-header">
    <div><span class="section-kicker">ACCOUNTS PREVIEW</span><h1 class="page-title">Full accounts and filing copy</h1><p class="page-subtitle">Read-only comparison generated from the current draft or its immutable approved snapshot.</p></div>
    <div class="module-actions"><a class="module-button secondary" href="{{ route('filings.show',$draft) }}">Back to filing</a></div>
</div>
@if($draft->approved_snapshot)
    <div class="module-alert success">Preview source: immutable snapshot v{{ $draft->snapshot_version }}.</div>
@else
    <div class="module-alert warning">Preview source: editable draft. This is not an approved set of accounts.</div>
@endif
<div class="module-card">
    <div class="result-top"><div><span class="section-kicker">COMPANY</span><h2>{{ $preview['company']['name'] ?? $draft->company_name }}</h2><p class="page-subtitle">{{ $preview['company']['number'] ?? $draft->company_number }}</p></div></div>
    <div class="result-grid">
        <div><small>Current period</small><strong>{{ $preview['period']['start'] ?? '—' }} to {{ $preview['period']['end'] ?? '—' }}</strong></div>
        <div><small>Comparative period</small><strong>{{ $preview['comparative']['start'] ?? '—' }} to {{ $preview['comparative']['end'] ?? '—' }}</strong></div>
        <div><small>Currency / rounding</small><strong>{{ $preview['disclosures']['currency'] ?? 'Not confirmed' }} / {{ $preview['disclosures']['rounding'] ?? 'Not confirmed' }}</strong></div>
    </div>
</div>
<div class="module-card">
    <div class="module-section-title"><div><h2>1. {{ $preview['fullAccounts']['title'] }}</h2><p>{{ $preview['fullAccounts']['description'] }}</p></div></div>
    <h3>Balance sheet and income statement figures</h3>
    <div class="table-wrap"><table class="module-table"><thead><tr><th>Item</th><th>Current year</th><th>Previous year</th></tr></thead><tbody>
    @foreach($preview['rows'] as $row)<tr><td>{{ $row['label'] }}</td><td>{{ $row['current'] === null ? 'Missing' : ($row['employees'] ? number_format($row['current']) : '£'.number_format($row['current'])) }}</td><td>{{ $row['previous'] === null ? 'Missing' : ($row['employees'] ? number_format($row['previous']) : '£'.number_format($row['previous'])) }}</td></tr>@endforeach
    @foreach($preview['totals'] as $row)<tr><td><strong>{{ $row['label'] }}</strong></td><td>{{ $row['current'] === null ? 'Missing' : '£'.number_format($row['current']) }}</td><td>{{ $row['previous'] === null ? 'Missing' : '£'.number_format($row['previous']) }}</td></tr>@endforeach
    </tbody></table></div>
    <h3>Companies Act and micro-entity statements</h3>
    @forelse($preview['statutoryStatements'] as $statement)<p>{{ $statement }}</p>@empty<p>Required statements are not yet confirmed in the disclosures.</p>@endforelse
    <h3>Statutory notes</h3>
    @forelse($preview['notes'] as $note)<p><strong>{{ $note['label'] }}:</strong> {{ $note['value'] }}</p>@empty<p>No narrative notes have been entered.</p>@endforelse
</div>
<div class="module-card">
    <div class="module-section-title"><div><h2>2. {{ $preview['filingCopy']['title'] }}</h2><p>{{ $preview['filingCopy']['description'] }}</p></div></div>
    <div class="module-alert warning">Phase 1 is configured for a full filing copy. The income statement is retained here; permitted omission must not be applied automatically and requires separate eligibility, current Companies House rules and accountant review.</div>
    <div class="table-wrap"><table class="module-table"><thead><tr><th>Item</th><th>Current year</th><th>Previous year</th></tr></thead><tbody>
    @foreach($preview['rows'] as $row)<tr><td>{{ $row['label'] }}</td><td>{{ $row['current'] === null ? 'Missing' : ($row['employees'] ? number_format($row['current']) : '£'.number_format($row['current'])) }}</td><td>{{ $row['previous'] === null ? 'Missing' : ($row['employees'] ? number_format($row['previous']) : '£'.number_format($row['previous'])) }}</td></tr>@endforeach
    @foreach($preview['totals'] as $row)<tr><td><strong>{{ $row['label'] }}</strong></td><td>{{ $row['current'] === null ? 'Missing' : '£'.number_format($row['current']) }}</td><td>{{ $row['previous'] === null ? 'Missing' : '£'.number_format($row['previous']) }}</td></tr>@endforeach
    </tbody></table></div>
    <h3>Companies Act and micro-entity statements</h3>
    @forelse($preview['statutoryStatements'] as $statement)<p>{{ $statement }}</p>@empty<p>Required statements are not yet confirmed in the disclosures.</p>@endforelse
    <h3>Statutory notes</h3>
    @forelse($preview['notes'] as $note)<p><strong>{{ $note['label'] }}:</strong> {{ $note['value'] }}</p>@empty<p>No narrative notes have been entered.</p>@endforelse
</div>
</x-app-layout>
