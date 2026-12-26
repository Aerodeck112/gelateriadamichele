@extends('admin.auth.layout')
@section('title', 'Autentificare')
@section('content')
<form method="post" action="{{ route('admin.login') }}">
  @csrf
  <label>E-mail <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
  <label>Parolă <input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn primary">Intră în panou</button>
</form>
<p><a href="{{ route('admin.password.request') }}">Am uitat parola</a></p>
@endsection
