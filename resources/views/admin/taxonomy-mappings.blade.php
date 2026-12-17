<x-app-layout>
<div class="module-header"><div><span class="section-kicker">ADMINISTRATION</span><h1 class="page-title">Taxonomy mapping register</h1><p class="page-subtitle">All QName mappings begin pending. Approve only after checking the applicable official taxonomy and accountant review.</p></div></div>
<div class="module-card"><p>Approved: {{ $readiness['approved'] }} / {{ $readiness['total'] }}</p><p>Generation readiness: <strong>{{ $readiness['ready'] ? 'Ready' : 'Blocked' }}</strong></p>
@if(!$readiness['ready'])<div class="module-alert warning">Missing or unapproved mappings: {{ implode(', ',$readiness['missing']) }}</div>@endif
@foreach($mappings as $mapping)
<form method="POST" action="{{ route('admin.taxonomy-mappings.update',$mapping) }}" class="module-section-title gateway-section">@csrf @method('PUT')
<div><h2>{{ $mapping->label }} <small>({{ $mapping->field_code }})</small></h2><p>{{ $mapping->statement }} · {{ $mapping->context_type }} · {{ $mapping->unit }} · {{ $mapping->status }}</p></div>
<div class="form-grid">
<label>QName<input name="qname" value="{{ $mapping->qname }}" placeholder="prefix:Concept" required></label>
<label>Namespace URI<input name="namespace" type="url" value="{{ $mapping->namespace }}" required></label>
<label>Taxonomy version<input name="taxonomy_version" value="{{ $mapping->taxonomy_version }}" placeholder="e.g. FRC 2026" required></label>
<label>Context<select name="context_type"><option value="instant" @selected($mapping->context_type==='instant')>Instant</option><option value="duration" @selected($mapping->context_type==='duration')>Duration</option></select></label>
<label>Unit<select name="unit"><option value="GBP" @selected($mapping->unit==='GBP')>GBP</option><option value="pure" @selected($mapping->unit==='pure')>Pure</option></select></label>
<label>Sign rule<select name="sign_rule"><option value="">Select</option><option value="positive" @selected($mapping->sign_rule==='positive')>Positive</option><option value="negative" @selected($mapping->sign_rule==='negative')>Negative</option><option value="as_reported" @selected($mapping->sign_rule==='as_reported')>As reported</option></select></label>
<label>Status<select name="status"><option value="PENDING" @selected($mapping->status!=='APPROVED')>Pending</option><option value="APPROVED" @selected($mapping->status==='APPROVED')>Approved</option></select></label>
</div><button class="module-button secondary" type="submit">Save mapping</button>
</form>
@endforeach
</div></x-app-layout>
