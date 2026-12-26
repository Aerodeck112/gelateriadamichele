@extends('admin.auth.layout')
@section('title', 'Coduri de recuperare')
@section('content')
<p>Verificarea în doi pași este activă. Păstrați aceste coduri într-un loc sigur: fiecare poate fi folosit o singură dată dacă pierdeți telefonul. <strong>Nu vor mai fi afișate.</strong></p>
<ul class="codes">@foreach ($codes as $c)<li><code>{{ $c }}</code></li>@endforeach</ul>
<p><a class="btn primary" href="{{ route('admin.dashboard') }}">Am salvat codurile</a></p>
@endsection
