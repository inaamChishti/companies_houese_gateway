<x-app-layout>
<div class="welcome-row" id="overview">
    <div>
        <div class="eyebrow dark-eyebrow">ACCOUNTS FILING WORKSPACE</div>
        <h1 class="page-title">Welcome back, {{ explode(' ', auth()->user()->name)[0] }}.</h1>
        <p class="page-subtitle">Prepare, validate and track eligible micro-entity accounts filings.</p>
    </div>
    <div class="date-chip">{{ now()->format('D, d M Y') }}</div>
</div>

<div class="filing-readiness-banner">
    <div class="readiness-symbol">!</div>
    <div class="readiness-copy">
        <strong>Filing gateway setup is not complete</strong>
        <p>Your workspace is available, but Companies House filing credentials, the approved accounts taxonomy and XML gateway configuration must be completed before submissions can be made.</p>
    </div>
    <span class="readiness-status">SETUP REQUIRED</span>
</div>

<div class="workflow-grid" style="margin-top:18px">
    <article class="workflow-card"><span class="section-kicker">YOUR WORKSPACE</span><h3>{{ $totalDrafts }}</h3><p>Filing drafts created by your account.</p></article>
    <article class="workflow-card"><span class="section-kicker">REJECTED FILINGS</span><h3>{{ $rejectedCount }}</h3><p>Submissions requiring correction and a new filing version.</p></article>
    <article class="workflow-card"><span class="section-kicker">UNKNOWN OUTCOMES</span><h3>{{ $unknownCount }}</h3><p>Must be reconciled before a new submission is prepared.</p></article>
    <article class="workflow-card"><span class="section-kicker">UPCOMING ESTIMATES</span><h3>{{ $upcomingDeadlines->count() }}</h3><p>Drafts with an estimated subsequent-accounts deadline in the next 120 days.</p></article>
</div>

@if($upcomingDeadlines->isNotEmpty())
<section class="content-card" style="margin-top:18px">
    <div class="card-heading"><div><span class="section-kicker">DEADLINE WATCH</span><h2>Upcoming estimated deadlines</h2><p>Estimates use nine months after the period end for subsequent private-company accounts. First accounts and extensions need separate confirmation.</p></div></div>
    @foreach($upcomingDeadlines as $item)
        <div class="scope-included"><span>!</span><div><strong>Draft #{{ $item['draft']->id }} — {{ $item['draft']->company_name }}</strong><small>Estimated deadline: {{ $item['due_date']->format('d M Y') }} ({{ $item['days_remaining'] }} days remaining)</small></div><a class="workflow-action" href="{{ route('filings.show',$item['draft']) }}">Open draft →</a></div>
    @endforeach
</section>
@endif

<div class="workflow-heading">
    <div><span class="section-kicker">YOUR FILING JOURNEY</span><h2>Accounts filing workflow</h2><p>Follow each stage in order. A filing cannot be submitted until it has passed validation and received authorised approval.</p></div>
</div>

<div class="workflow-grid">
    <article class="workflow-card workflow-primary" id="new-filing">
        <div class="workflow-card-top"><span class="workflow-number">01</span><span class="workflow-step-state">START HERE</span></div>
        <div class="workflow-icon icon-search"><svg viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg></div>
        <h3>Find your company</h3>
        <p>Enter a Companies House company number and review the company status and accounting dates before starting a filing.</p>
        <a class="workflow-action" href="{{ route('companies.lookup') }}">Company lookup <span>→</span></a>
    </article>
    <article class="workflow-card" id="csv-template">
        <div class="workflow-card-top"><span class="workflow-number">02</span><span class="workflow-step-state">CSV IMPORT</span></div>
        <div class="workflow-icon icon-file"><svg viewBox="0 0 24 24" fill="none"><path d="M6 3h8l4 4v14H6zM14 3v5h5M9 12h6M9 16h6"/></svg></div>
        <h3>Import accounts figures</h3>
        <p>Use the application CSV format to import approved current and comparative figures. Missing values will not be treated as zero.</p>
        <a class="workflow-action" href="{{ route('filings.import') }}">Import figures <span>→</span></a>
    </article>
    <article class="workflow-card" id="validation">
        <div class="workflow-card-top"><span class="workflow-number">03</span><span class="workflow-step-state">CHECK INPUT</span></div>
        <div class="workflow-icon icon-check"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6"/></svg></div>
        <h3>Validate and review</h3>
        <p>CSV structure, required fields, whole-pound values and preliminary balance-sheet calculations are checked. Statutory and taxonomy validation still require approved mappings and accountant review.</p>
        <a class="workflow-action" href="{{ route('filings.import') }}#drafts">Review imported drafts <span>→</span></a>
    </article>
    <article class="workflow-card" id="approval">
        <div class="workflow-card-top"><span class="workflow-number">04</span><span class="workflow-step-state">AUTHORISATION</span></div>
        <div class="workflow-icon icon-approval"><svg viewBox="0 0 24 24" fill="none"><path d="M7 3h10v4H7zM5 7h14v14H5zM9 14l2 2 4-4"/></svg></div>
        <h3>Approve accounts</h3>
        <p>Complete statutory disclosures, independent accountant review and director confirmation before creating an immutable filing snapshot.</p>
        <span class="workflow-action">Approval record <span>→</span></span>
    </article>
    <article class="workflow-card" id="submission">
        <div class="workflow-card-top"><span class="workflow-number">05</span><span class="workflow-step-state">GATEWAY</span></div>
        <div class="workflow-icon icon-send"><svg viewBox="0 0 24 24" fill="none"><path d="m22 2-7 20-4-9-9-4 20-7ZM22 2 11 13"/></svg></div>
        <h3>Submit to Companies House</h3>
        <p>Local package preparation and simulated submission are available. External Companies House transmission remains disabled pending approved configuration and explicit authorisation.</p>
        <span class="workflow-action">Gateway submission <span>→</span></span>
    </article>
    <article class="workflow-card" id="tracking">
        <div class="workflow-card-top"><span class="workflow-number">06</span><span class="workflow-step-state">TRACK RESULT</span></div>
        <div class="workflow-icon icon-track"><svg viewBox="0 0 24 24" fill="none"><path d="M4 12a8 8 0 1 0 2.3-5.6L4 8.5M4 4v4.5h4.5M12 7v5l3 2"/></svg></div>
        <h3>Track filing status</h3>
        <p>Mock status polling and a guarded test-status workflow are implemented. Only a confirmed final ACCEPT response can mark a submission as accepted; this has not been verified against Companies House.</p>
        <a class="workflow-action" href="{{ route('filings.import') }}#drafts">View filing drafts <span>→</span></a>
    </article>
</div>

<div class="dashboard-bottom-grid">
    <section class="content-card lifecycle-card" id="filing-history">
        <div class="card-heading"><div><span class="section-kicker">SUBMISSION LIFECYCLE</span><h2>Filing status stages</h2><p>Every submission moves through a controlled status sequence.</p></div></div>
        <div class="lifecycle-track">
            <div class="lifecycle-stage"><span class="stage-dot"></span><strong>Draft</strong></div>
            <span class="stage-line"></span>
            <div class="lifecycle-stage"><span class="stage-dot"></span><strong>Validated</strong></div>
            <span class="stage-line"></span>
            <div class="lifecycle-stage"><span class="stage-dot"></span><strong>Approved</strong></div>
            <span class="stage-line"></span>
            <div class="lifecycle-stage"><span class="stage-dot"></span><strong>Submitted</strong></div>
            <span class="stage-line"></span>
            <div class="lifecycle-stage"><span class="stage-dot"></span><strong>Pending</strong></div>
        </div>
        <div class="lifecycle-outcomes"><span class="outcome-accepted">Accepted</span><span class="outcome-rejected">Rejected</span><span class="outcome-unknown">Unknown</span></div>
        <p class="lifecycle-note">Only a confirmed final acceptance response can be shown as Filed. Uncertain transmissions must be reconciled before retrying.</p>
    </section>

    <section class="content-card scope-card">
        <div class="card-heading"><div><span class="section-kicker">MVP SCOPE</span><h2>What this gateway supports</h2><p>Initial product boundaries</p></div></div>
        <div class="scope-included"><span>✓</span><div><strong>Initial filing type</strong><small>Eligible unaudited micro-entity accounts under FRS 105, subject to official variant confirmation.</small></div></div>
        <div class="scope-included"><span>✓</span><div><strong>One company per filing</strong><small>One accounting period and manually approved figures per submission.</small></div></div>
        <div class="scope-excluded"><span>×</span><div><strong>Not an accounting system</strong><small>No bookkeeping, payroll, VAT, bank feeds, tax calculations or CT600 filing.</small></div></div>
    </section>
</div>

<div class="dashboard-disclaimer">This workspace is not yet connected to the Companies House XML filing gateway. No filing can be submitted from this screen until official specifications, test credentials and the supported accounts variant have been configured and tested.</div>
</x-app-layout>
