@extends('site.layout')
@php
  $hero = $site->get('hero'); $scene = $site->get('scena');
  $first = $flavors->first();
  $jsonLd = $locations->map(fn ($l) => \App\Domain\Content\Services\StructuredData::shop($l))->filter()->values()->all();
  $steps = collect($production['sections'] ?? [])->firstWhere('type', 'steps');
  $prodImage = collect($production['sections'] ?? [])->firstWhere('type', 'image');
  $storyText = collect($story['sections'] ?? [])->where('type', 'text')->take(2);
@endphp
@section('content')
<section class="hero" @if ($first) style="--flavor: {{ $first->color }}; --flavor-accent: {{ $first->accent }}" @endif>
  <div class="hero-copy">
    <h1>{{ $hero['title'] }}</h1>
    @if ($hero['text'])<p class="lead">{{ $hero['text'] }}</p>@endif
    <p class="hero-actions"><a class="btn btn-primary" href="/arome">Descoperă aromele</a> <a class="btn" href="/locatii" data-track="vezi_locatii">Vezi locațiile</a></p>
  </div>
  <div class="hero-stage" data-scene="{{ json_encode(['enabled' => (bool) $scene['enabled'], 'config' => $scene]) }}">
    <div class="stage-static">
      @if ($first?->media)<x-picture :media="$first->media" class="flavor-photo" priority sizes="(min-width: 900px) 220px, 34vw" />@endif
      @include('site.partials.cone')
    </div>
    <canvas class="stage-canvas" aria-hidden="true" hidden></canvas>
    @if ($flavors->isNotEmpty())
    <p class="flavor-name" aria-live="polite"><span data-flavor-name>{{ $first->name }}</span></p>
    <fieldset class="flavor-picker">
      <legend class="sr-only">Alege aroma</legend>
      <div class="flavor-track">
      @foreach ($flavors as $f)
        <label class="flavor-chip" style="--chip: {{ $f->color }}">
          <input type="radio" name="aroma" value="{{ $f->slug }}" @checked($loop->first)
            data-flavor="{{ json_encode(['slug' => $f->slug, 'name' => $f->name, 'color' => $f->color, 'accent' => $f->accent, 'texture' => $f->texture, 'topping' => $f->topping,
              'photo' => $f->media ? \App\Domain\Content\Services\MediaService::url(collect($f->media->variants)->where('format', 'webp')->sortBy('w')->first()['path'] ?? $f->media->path) : null, 'alt' => $f->media?->alt], JSON_UNESCAPED_UNICODE) }}">
          <span>{{ $f->name }}</span>
        </label>
      @endforeach
      </div>
    </fieldset>
    @endif
  </div>
</section>

@if ($steps || $prodImage)
<section class="band production" id="productie" aria-labelledby="h-productie">
  <svg class="spatula-line" viewBox="0 0 1200 600" preserveAspectRatio="none" aria-hidden="true"><path d="M-20 80 C 260 -40, 420 260, 640 220 S 980 40, 1220 300 S 900 620, 560 560" pathLength="1"/></svg>
  <div class="wrap">
    <h2 id="h-productie">De la laborator la cornet</h2>
    @if ($prodImage && $prodImage['media'])<figure class="figure lab-photo"><x-picture :media="$prodImage['media']" sizes="(min-width: 900px) 560px, 100vw" /></figure>@endif
    @if ($steps)@include('site.partials.sections', ['sections' => [$steps]])@endif
    <p><a class="btn" href="/cum-producem">Cum producem</a></p>
  </div>
</section>
@endif

@if ($locations->isNotEmpty() && $flavors->isNotEmpty())
<section class="band today" id="azi" aria-labelledby="h-azi">
  <div class="wrap">
    <h2 id="h-azi">Ce găsești azi?</h2>
    <div class="tabs" role="tablist" aria-label="Alege gelateria">
      @foreach ($locations as $l)<button type="button" role="tab" id="tab-{{ $l->id }}" aria-controls="azi-{{ $l->id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (!$loop->first) tabindex="-1" @endif data-track="alege_locatie" data-track-label="{{ $l->slug }}">{{ $l->name }}</button>@endforeach
    </div>
    @foreach ($locations as $l)@php $t = $today[$l->id]; @endphp
    <div role="tabpanel" id="azi-{{ $l->id }}" aria-labelledby="tab-{{ $l->id }}" @if (!$loop->first) hidden @endif>
      @if ($t['fresh'])
        <p class="today-note">Disponibil azi la {{ $l->name }} · actualizat la <time datetime="{{ $t['updated_at']->toIso8601String() }}">{{ $t['updated_at']->format('H:i') }}</time></p>
      @else
        <p class="today-note">Lista de azi nu a fost încă publicată pentru {{ $l->name }}. Mai jos sunt aromele din catalogul nostru; disponibilitatea se confirmă la gelaterie.</p>
      @endif
      <ul class="flavor-list">@foreach ($t['flavors'] as $f)<li style="--chip: {{ $f->color }}">{{ $f->name }}</li>@endforeach</ul>
    </div>
    @endforeach
  </div>
</section>
@endif

@if ($locations->isNotEmpty())
<section class="band" id="locatii" aria-labelledby="h-locatii">
  <div class="wrap">
    <h2 id="h-locatii">Gelateriile noastre din {{ $org['city'] }}</h2>
    <p><button type="button" class="btn" data-nearest hidden>Arată cea mai apropiată gelaterie</button></p>
    <div class="loc-grid">@foreach ($locations as $l)@include('site.partials.location-card')@endforeach</div>
  </div>
</section>
@endif

@if ($story)
<section class="band story" aria-labelledby="h-poveste"><div class="wrap narrow">
  <h2 id="h-poveste">{{ $story['title'] }}</h2>
  @include('site.partials.sections', ['sections' => $storyText->all()])
  <p><a class="btn" href="/despre-noi">Povestea noastră</a></p>
</div></section>
@endif

<section class="band events" aria-labelledby="h-evenimente"><div class="wrap narrow">
  <h2 id="h-evenimente">Gelato pentru evenimente</h2>
  <p>Spuneți-ne data, localitatea și numărul de invitați, iar noi revenim cu o ofertă.</p>
  <p><a class="btn btn-primary" href="/evenimente">Cere o ofertă</a></p>
</div></section>

@if ($gallery && $gallery->items->isNotEmpty())
<section class="band" aria-labelledby="h-galerie"><div class="wrap">
  <h2 id="h-galerie">Galerie</h2>
  <div class="gallery-strip">@foreach ($gallery->items->sortBy('sort')->take(6) as $it)<x-picture :media="$it->media" sizes="(min-width: 900px) 300px, 50vw" />@endforeach</div>
  <p><a class="btn" href="/galerie">Vezi toată galeria</a></p>
</div></section>
@endif

@if ($page)<section class="band"><div class="wrap narrow prose">@include('site.partials.sections', ['sections' => $page['sections']])</div></section>@endif
@endsection
