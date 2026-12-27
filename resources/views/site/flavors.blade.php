@extends('site.layout')
@php $descriptionDefault = 'Aromele de gelato artizanal de la Gelateria da Michele din '.$org['city'].'.'; @endphp
@section('pagehero')<h1>Arome</h1>@endsection
@section('content')
<div class="wrap page">
  @if ($page)<div class="prose narrow">@include('site.partials.sections', ['sections' => $page['sections']])</div>@endif
  <p class="hint">Disponibilitatea diferă de la o zi la alta și de la un punct la altul. Pentru informații despre alergeni, întrebați personalul gelateriei.</p>
  @if ($flavors->isEmpty())<p>Catalogul de arome este în curs de actualizare.</p>@else
  <div class="flavor-grid">
  @foreach ($flavors as $f)
    <article class="flavor" id="{{ $f->slug }}" style="--chip: {{ $f->color }}; --flavor: {{ $f->color }}; --flavor-accent: {{ $f->accent }}">
      @if ($f->media)<x-picture :media="$f->media" sizes="(min-width: 900px) 360px, 100vw" />@else<div class="flavor-cone" aria-hidden="true"><span class="flavor-no">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>@include('site.partials.cone', ['decorative' => true])</div>@endif
      <h2>{{ $f->name }}</h2>
      @if ($f->description)<p>{{ $f->description }}</p>@endif
      @if ($f->labels)<p class="tags">@foreach ($f->labels as $t)<span>{{ $t }}</span>@endforeach</p>@endif
      @if ($f->allergens_verified && $f->allergens)<p class="allergens"><strong>Alergeni:</strong> {{ implode(', ', $f->allergens) }}</p>@endif
      @if ($f->production_page_path)<p><a href="{{ $f->production_page_path }}">Cum o producem</a></p>@endif
    </article>
  @endforeach
  </div>@endif
</div>
@endsection
