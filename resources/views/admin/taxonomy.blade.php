<x-app-layout>
<div class="module-header"><div><span class="section-kicker">ADMINISTRATION</span><h1 class="page-title">Taxonomy mapping register</h1><p class="page-subtitle">QName, namespace, context and taxonomy version must be verified before a mapping is usable.</p></div></div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="module-alert error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="module-card"><p><strong>{{ $readiness['approved'] }} / {{ $readiness['total'] }}</strong> mappings approved. {{ count($readiness['missing']) }} incomplete.</p><p class="module-warning">Do not approve guessed concepts. Accountant review is required for mapping correctness and disclosure relationships.</p></div>
@foreach($mappings as $mapping)
<form class="module-card" method="POST" action="{{ route('admin.taxonomy-mappings.update',$mapping) }}">@csrf @method('PUT')
<div class="result-top"><div><h2>{{ $mapping->field_code }}</h2><p>{{ $mapping->label }} · {{ $mapping->statement }} · {{ $mapping->context_type }} / {{ $mapping->unit }}</p></div><span class="draft-status">{{ $mapping->status }}</span></div>
<div class="settings-grid">
<div><label>QName (e.g. prefix:Concept)</label><input class="module-input" name="qname" value="{{ $mapping->qname }}"></div>
<div><label>Namespace URI</label><input class="module-input" name="namespace" value="{{ $mapping->namespace }}"></div>
<div><label>Taxonomy version</label><input class="module-input" name="taxonomy_version" value="{{ $mapping->taxonomy_version }}"></div>
<div><label>Sign rule</label><select class="module-input" name="sign_rule"><option value="">Select</option>@foreach(['positive','negative','as_reported'] as $rule)<option value="{{ $rule }}" @selected($mapping->sign_rule===$rule)>{{ $rule }}</option>@endforeach</select></div>
<div><label>Dimensions JSON</label><input class="module-input" name="dimensions" value="{{ $mapping->dimensions ? json_encode($mapping->dimensions) : '' }}"></div>
<div><label>Status</label><select class="module-input" name="status"><option>PENDING</option><option @selected($mapping->status==='APPROVED')>APPROVED</option><option @selected($mapping->status==='REJECTED')>REJECTED</option></select></div>
</div><div class="module-actions"><button class="module-button" type="submit">Save mapping</button></div>
</form>
@endforeach
</x-app-layout>