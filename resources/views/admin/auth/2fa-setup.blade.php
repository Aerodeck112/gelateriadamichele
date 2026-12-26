@extends('admin.auth.layout')
@section('title', 'Activare verificare în doi pași')
@section('content')
<p>Rolul dumneavoastră cere al doilea factor. Adăugați în aplicația de autentificare (Google Authenticator, Authy, 1Password) cheia de mai jos, apoi introduceți codul afișat.</p>
<p class="secret"><code>{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
<p class="hint">Legătură pentru aplicație: <a href="{{ $uri }}">deschide în aplicația de autentificare</a></p>
<form method="post" action="{{ route('admin.2fa.confirm') }}">
  @csrf
  <label>Cod din 6 cifre <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" required autofocus></label>
  <button class="btn primary">Activează</button>
</form>
<form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn link">Ieșire</button></form>
@endsection
