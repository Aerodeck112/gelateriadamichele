@extends('site.layout')
@php $jsonLd = $locations->map(fn ($l) => \App\Domain\Content\Services\StructuredData::shop($l))->filter()->values()->all(); $descriptionDefault = 'Unde găsești Gelateria da Michele în '.$org['city'].': adrese, program și traseu pentru fiecare punct.'; @endphp
@section('pagehero')<h1>Unde ne găsești în {{ $org['city'] }}</h1>@endsection
@section('content')
<div class="wrap page">
  @if ($page)<div class="prose narrow">@include('site.partials.sections', ['sections' => $page['sections']])</div>@endif
  @if ($locations->isEmpty())<p>Lista punctelor este în curs de actualizare. Pentru informații, <a href="/contact">scrieți-ne</a>.</p>@else
  <p><button type="button" class="btn" data-nearest hidden>Arată cea mai apropiată gelaterie</button> <span class="hint">Distanța se calculează doar în browserul dumneavoastră, la cerere.</span></p>
  <div class="loc-grid">@foreach ($locations as $l)@include('site.partials.location-card')@endforeach</div>@endif
</div>
@endsection
