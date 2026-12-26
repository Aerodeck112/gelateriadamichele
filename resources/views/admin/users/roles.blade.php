@extends('admin.layout')
@section('title', 'Roluri și permisiuni')
@section('content')
@php $has = function ($role, $p) { [$r, $a] = explode('.', $p); $g = $role->permissions->pluck('permission'); return $g->contains('*') || $g->contains($p) || $g->contains("$r.*") || $g->contains("*.$a"); }; $can = auth()->user()->allows('utilizatori.editeaza', null, true); @endphp
@foreach ($roles->concat($can ? [new \App\Domain\Access\Models\Role] : []) as $role)
<details class="section" @if (!$role->exists) open @endif><summary><strong>{{ $role->exists ? $role->name : 'Rol nou' }}</strong>@if ($role->requires_2fa) <span class="badge info">2FA obligatoriu</span>@endif</summary>
@if ($role->code === 'administrator')<p class="hint">Administratorul are toate drepturile, pe toate locațiile, cu verificare în doi pași obligatorie.</p>@else
<form method="post" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}">@csrf
  <div class="filters"><label>Nume <input name="name" value="{{ $role->name }}" required></label><label>Cod <input name="code" value="{{ $role->code }}" required pattern="[a-z0-9_\-]+"></label>
  <label class="check"><input type="checkbox" name="requires_2fa" value="1" @checked($role->requires_2fa)> 2FA obligatoriu</label></div>
  <div class="table-wrap"><table><thead><tr><th>Resursă</th>@foreach ($actions as $al)<th>{{ $al }}</th>@endforeach</tr></thead><tbody>
  @foreach ($resources as $rk => $rl)<tr><th scope="row">{{ $rl }}</th>@foreach ($actions as $ak => $al)<td><input type="checkbox" name="permissions[]" value="{{ $rk }}.{{ $ak }}" aria-label="{{ $rl }}: {{ $al }}" @checked($role->exists && $has($role, "$rk.$ak")) @disabled(!$can)></td>@endforeach</tr>@endforeach
  </tbody></table></div>
  @if ($can)<p><button class="btn primary">Salvează rolul</button></p>@endif
</form>@endif
</details>
@endforeach
@endsection
