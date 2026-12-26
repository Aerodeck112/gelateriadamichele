@php $site = app(\App\Domain\Content\Services\Site::class); $org = $site->get('organizatie'); $theme = null; $meta = ['title' => 'Pagina nu a fost găsită', 'path' => request()->getPathInfo(), 'noindex' => true]; @endphp
@extends('site.layout')
@section('content')
<div class="wrap narrow page"><h1>Pagina nu a fost găsită</h1><p>Adresa căutată nu există sau a fost mutată.</p>
<p><a class="btn btn-primary" href="/">Pagina principală</a> <a class="btn" href="/locatii">Locații</a> <a class="btn" href="/arome">Arome</a></p></div>
@endsection
