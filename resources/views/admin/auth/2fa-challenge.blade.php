@extends('admin.auth.layout')
@section('title', 'Verificare în doi pași')
@section('content')
<form method="post" action="{{ route('admin.2fa.verify') }}">
  @csrf
  <label>Cod din aplicație sau cod de recuperare <input name="code" autocomplete="one-time-code" required autofocus></label>
  <button class="btn primary">Verifică</button>
</form>
<form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn link">Ieșire</button></form>
@endsection
