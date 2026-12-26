@extends('admin.auth.layout')
@section('title', 'Resetare parolă')
@section('content')
<form method="post" action="{{ route('admin.password.email') }}">
  @csrf
  <label>E-mail <input type="email" name="email" required autofocus></label>
  <button class="btn primary">Trimite linkul de resetare</button>
</form>
<p><a href="{{ route('admin.login') }}">Înapoi la autentificare</a></p>
@endsection
