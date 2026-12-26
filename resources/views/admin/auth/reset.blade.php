@extends('admin.auth.layout')
@section('title', 'Parolă nouă')
@section('content')
<form method="post" action="{{ route('admin.password.update') }}">
  @csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <label>E-mail <input type="email" name="email" value="{{ old('email', $email) }}" required></label>
  <label>Parolă nouă <input type="password" name="password" required autocomplete="new-password" minlength="10"></label>
  <label>Confirmă parola <input type="password" name="password_confirmation" required autocomplete="new-password"></label>
  <p class="hint">Minimum 10 caractere, litere mari și mici, cifre.</p>
  <button class="btn primary">Schimbă parola</button>
</form>
@endsection
