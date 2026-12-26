@extends('admin.layout')
@section('title', 'Utilizatori')
@section('actions')@if (auth()->user()->allows('utilizatori.editeaza', null, true))<a class="btn primary" href="{{ route('admin.users.create') }}">Adaugă utilizator</a>@endif @endsection
@section('content')
<div class="table-wrap"><table><thead><tr><th>Nume</th><th>E-mail</th><th>Roluri</th><th>2FA</th><th>Activ</th><th></th></tr></thead><tbody>
@foreach ($users as $u)<tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td>
<td>@foreach ($u->roles as $r)<span class="badge">{{ $r->name }}{{ $r->pivot->location_id ? ' · '.($locations[$r->pivot->location_id] ?? '?') : '' }}</span> @endforeach</td>
<td>{{ $u->hasTwoFactor() ? 'activ' : '—' }}</td><td>{{ $u->active ? 'Da' : 'Nu' }}</td>
<td class="row-actions">@if (auth()->user()->allows('utilizatori.editeaza', null, true))<a href="{{ route('admin.users.edit', $u) }}">Editează</a>
@if ($u->hasTwoFactor())<form method="post" action="{{ route('admin.users.2fa', $u) }}" data-confirm="Resetați 2FA pentru acest utilizator?">@csrf<button class="btn link">Resetează 2FA</button></form>@endif @endif</td></tr>@endforeach
</tbody></table></div>
@endsection
