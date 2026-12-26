@extends('admin.layout')
@section('title', $user->exists ? 'Editare utilizator' : 'Utilizator nou')
@section('content')
<form method="post" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="form">@csrf
  <div class="field"><label for="un">Nume</label><input id="un" name="name" value="{{ old('name', $user->name) }}" required></div>
  <div class="field"><label for="ue">E-mail</label><input id="ue" type="email" name="email" value="{{ old('email', $user->email) }}" required></div>
  <div class="field"><label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $user->active))> Cont activ</label></div>
  <h2>Roluri</h2><p class="hint">Un rol poate fi valabil pentru toate locațiile sau doar pentru una. Adăugați același rol de mai multe ori pentru mai multe locații.</p>
  @php $rows = old('assignments', $user->exists ? $user->roles->map(fn ($r) => ['role_id' => $r->id, 'location_id' => $r->pivot->location_id])->all() : [[]]); @endphp
  <table><tbody id="assign">@foreach ($rows as $n => $a)@include('admin.users.assign', ['n' => $n, 'a' => $a])@endforeach</tbody></table>
  <template id="assign-tpl">@include('admin.users.assign', ['n' => '__i__', 'a' => []])</template>
  <p><button type="button" class="btn" data-add-row="assign-tpl" data-target="assign">+ Rol</button></p>
  @unless ($user->exists)<p class="hint">Nu se setează nicio parolă aici: utilizatorul primește un e-mail și își alege singur parola.</p>@endunless
  <div class="form-actions"><button class="btn primary">Salvează</button><a class="btn" href="{{ route('admin.users.index') }}">Renunță</a></div>
</form>
@endsection
