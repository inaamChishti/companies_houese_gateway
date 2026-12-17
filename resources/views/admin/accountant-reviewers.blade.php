<x-app-layout>
<div class="module-header"><div><span class="section-kicker">ADMINISTRATION</span><h1 class="page-title">Accountant reviewers</h1><p class="page-subtitle">Assign this permission only to the qualified accountancy reviewer appointed for this project.</p></div></div>
@if(session('status'))<div class="module-alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="module-alert error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="module-card"><div class="table-wrap"><table class="module-table"><thead><tr><th>User</th><th>Email</th><th>Admin</th><th>Accountant reviewer</th><th>Action</th></tr></thead><tbody>
@foreach($users as $user)
<tr><td>{{ $user->name }}</td><td>{{ $user->email }}</td><td>{{ $user->is_admin ? 'Yes' : 'No' }}</td><td>{{ $user->is_accountant ? 'Enabled' : 'Disabled' }}</td><td><form method="POST" action="{{ route('admin.users.accountant-reviewer',$user) }}">@csrf @method('PUT')<input type="hidden" name="is_accountant" value="{{ $user->is_accountant ? 0 : 1 }}"><button class="module-button secondary" type="submit">{{ $user->is_accountant ? 'Remove reviewer access' : 'Assign reviewer access' }}</button></form></td></tr>
@endforeach
</tbody></table></div><div class="module-warning">This permission only controls access inside this application. It does not verify professional qualification, engagement terms or authority to approve accounts. The project owner must confirm the named reviewer independently.</div></div>
</x-app-layout>
