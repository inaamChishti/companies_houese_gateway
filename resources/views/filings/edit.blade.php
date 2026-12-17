<x-app-layout>
<div class="module-header"><div><span class="section-kicker">FILING DRAFT #{{ $draft->id }}</span><h1 class="page-title">Edit accounts figures</h1><p class="page-subtitle">Changes are recorded in the draft history and all preliminary checks are rerun when saved.</p></div><a class="module-button secondary" href="{{ route('filings.show',$draft) }}">Cancel</a></div>
@if($errors->any())<div class="module-alert error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="module-card"><form method="POST" action="{{ route('filings.update',$draft) }}">@csrf @method('PUT')
<div class="settings-grid">
<div><label>Company name</label><input class="module-input" name="company_name" value="{{ old('company_name',$draft->company_name) }}" required></div>
<div><label>Company status</label><input class="module-input" name="company_status" value="{{ old('company_status',$draft->company_status) }}"></div>
<div><label>Accounting period start</label><input class="module-input" type="date" name="period_start" value="{{ old('period_start',$draft->period_start?->format('Y-m-d')) }}" required></div>
<div><label>Accounting period end</label><input class="module-input" type="date" name="period_end" value="{{ old('period_end',$draft->period_end?->format('Y-m-d')) }}" required></div>
</div>
<div class="module-section-title gateway-section"><div><h2>Accounts values</h2><p>Enter whole GBP amounts only. Keep both years populated; zero must be entered explicitly.</p></div></div>
<div class="table-wrap"><table class="module-table"><thead><tr><th>CSV field</th><th>Current year (£)</th><th>Previous year (£)</th></tr></thead><tbody>
@foreach($fields as $field)
<tr><td><strong>{{ $field }}</strong></td>
@foreach(['current_year','previous_year'] as $year)
<td><input class="module-input" style="min-width:130px" inputmode="numeric" name="figures[{{ $field }}][{{ $year }}]" value="{{ old('figures.'.$field.'.'.$year, $draft->imported_figures[$field][$year] ?? '') }}" required></td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
<div class="module-warning">Saving updates the draft and invalidates reliance on any previous review. This editor does not provide accountant approval or statutory sign-off.</div>
<div class="module-actions"><button class="module-button" type="submit">Save changes &amp; revalidate</button></div>
</form></div>
</x-app-layout>
