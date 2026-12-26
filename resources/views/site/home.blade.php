@extends('site.layout')
@php
  $hero = $site->get('hero'); $scene = $site->get('scena');
  $first = $flavors->first(); $acasa = $site->get('acasa'); $overHero = true;
  $heroMedia = $site->media($hero['media_id'] ?? null);
  $storyMedia = collect($acasa['story_media'])->map(fn ($id) => $site->media($id))->filter()->values();
  $eventsMedia = collect($acasa['events_media'])->map(fn ($id) => $site->media($id))->filter()->values();
  $jsonLd = $locations->map(fn ($l) => \App\Domain\Content\Services\StructuredData::shop($l))->filter()->values()->all();
  $jsonLd[] = \App\Domain\Content\Services\StructuredData::faq($faq);
  $steps = collect($production['sections'] ?? [])->firstWhere('type', 'steps');
  $prodImage = collect($production['sections'] ?? [])->firstWhere('type', 'image');
  $storyText = collect($story['sections'] ?? [])->where('type', 'text')->take(2);
@endphp
@section('content')
<section class="hero @if (!$heroMedia) hero-plain @endif">
  @if ($heroMedia)<x-picture :media="$heroMedia" class="hero-photo" priority sizes="100vw" alt="" />@endif
  <div class="hero-copy">
    @php $words = preg_split('/\s+/', trim($hero['title'])); $half = (int) ceil(count($words) / 2); @endphp
    <h1 aria-label="{{ $hero['title'] }}"><span class="line" aria-hidden="true"><span>{{ implode(' ', array_slice($words, 0, count($words) > 2 ? 1 : $half)) }}</span></span> <span class="line" aria-hidden="true"><span>{{ implode(' ', array_slice($words, count($words) > 2 ? 1 : $half)) }}</span></span></h1>
    @if ($hero['text'])<p class="lead">{{ $hero['text'] }}</p>@endif
  </div>
  <a class="scroll-cue" href="#poveste" aria-label="Derulează la poveste"><span aria-hidden="true"></span></a>
</section>

@if ($flavors->isNotEmpty())
<div class="marquee flavor-marquee" aria-hidden="true"><div class="marquee-track">@for ($k = 0; $k < 2; $k++)<p>@foreach ($flavors as $f)<span style="--chip: {{ $f->color }}">{{ $f->name }}</span>@endforeach</p>@endfor</div></div>
<svg class="drip drip-navy" viewBox="0 0 1440 100" preserveAspectRatio="none" aria-hidden="true" data-reveal><path d="M0 0H1440V18C1410 18 1404 62 1380 62S1352 18 1322 18S1296 40 1270 40S1240 18 1205 18S1182 84 1154 84S1128 18 1096 18S1060 30 1030 30S1004 18 968 18S944 70 918 70S892 18 860 18S820 26 790 26S762 18 726 18S700 92 672 92S646 18 612 18S580 36 548 36S520 18 484 18S460 58 434 58S408 18 372 18S340 28 306 28S280 18 244 18S220 76 194 76S168 18 130 18S96 34 64 34S30 18 0 18Z"/></svg>
@endif

@if ($story)
<section class="band split story" id="poveste" aria-labelledby="h-poveste">
  @if ($storyMedia->isNotEmpty())<div data-reveal class="duo @if ($storyMedia->count() > 1) duo-overlap @endif">@foreach ($storyMedia->take(2) as $m)<x-picture :media="$m" sizes="(min-width: 900px) 30vw, 70vw" />@endforeach</div>@endif
  <div class="split-copy" data-reveal>
    <p class="eyebrow">{{ $acasa['story_eyebrow'] }}</p>
    <h2 id="h-poveste">{{ $story['title'] }}</h2>
    @include('site.partials.sections', ['sections' => $storyText->take(1)->all()])
    <p><a class="btn btn-primary" href="/despre-noi">Citește mai mult</a></p>
  </div>
</section>
@endif

@if ($flavors->isNotEmpty())
<section class="journey flavors-band" aria-labelledby="h-arome" data-journey data-flavor-scope style="--flavor: {{ $first->color }}; --flavor-accent: {{ $first->accent }}; --n: {{ $flavors->count() }}">
  <div class="journey-pin">
    <svg class="drip drip-in drip-bg" viewBox="0 0 1440 100" preserveAspectRatio="none" aria-hidden="true" data-reveal><path d="M0 0H1440V18C1410 18 1404 62 1380 62S1352 18 1322 18S1296 40 1270 40S1240 18 1205 18S1182 84 1154 84S1128 18 1096 18S1060 30 1030 30S1004 18 968 18S944 70 918 70S892 18 860 18S820 26 790 26S762 18 726 18S700 92 672 92S646 18 612 18S580 36 548 36S520 18 484 18S460 58 434 58S408 18 372 18S340 28 306 28S280 18 244 18S220 76 194 76S168 18 130 18S96 34 64 34S30 18 0 18Z"/></svg>
    <p class="flavor-ghost" aria-hidden="true" data-flavor-ghost>{{ $first->name }}</p>
    <div class="split-copy journey-copy">
      <p class="eyebrow">Arome</p>
      <h2 id="h-arome">Alege aroma</h2>
      <p class="journey-count" aria-hidden="true"><span data-flavor-index>01</span> / {{ str_pad($flavors->count(), 2, '0', STR_PAD_LEFT) }}</p>
      <p class="flavor-name" aria-live="polite"><span data-flavor-name>{{ $first->name }}</span></p>
      <p class="journey-hint">Derulează sau atinge o aromă și vezi-o în cornet.</p>
      <p><a class="btn btn-primary" href="/arome">Vezi toate aromele</a></p>
    </div>
    <div class="hero-stage" data-scene="{{ json_encode(['enabled' => (bool) $scene['enabled'], 'config' => $scene]) }}">
      <div class="stage-static">@include('site.partials.cone')</div>
      <canvas class="stage-canvas" aria-hidden="true" hidden></canvas>
      <fieldset class="flavor-picker">
        <legend class="sr-only">Alege aroma</legend>
        <div class="flavor-track">
        @foreach ($flavors as $f)
          <label class="flavor-chip" style="--chip: {{ $f->color }}">
            <input type="radio" name="aroma" value="{{ $f->slug }}" @checked($loop->first)
              data-flavor="{{ json_encode(['slug' => $f->slug, 'name' => $f->name, 'color' => $f->color, 'accent' => $f->accent, 'texture' => $f->texture, 'topping' => $f->topping], JSON_UNESCAPED_UNICODE) }}">
            <span>{{ $f->name }}</span>
          </label>
        @endforeach
        </div>
      </fieldset>
    </div>
    <span class="journey-rail" aria-hidden="true"></span>
  </div>
  <svg class="drip drip-out" viewBox="0 0 1440 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1440V18C1410 18 1404 62 1380 62S1352 18 1322 18S1296 40 1270 40S1240 18 1205 18S1182 84 1154 84S1128 18 1096 18S1060 30 1030 30S1004 18 968 18S944 70 918 70S892 18 860 18S820 26 790 26S762 18 726 18S700 92 672 92S646 18 612 18S580 36 548 36S520 18 484 18S460 58 434 58S408 18 372 18S340 28 306 28S280 18 244 18S220 76 194 76S168 18 130 18S96 34 64 34S30 18 0 18Z"/></svg>
</section>
@endif

<section class="statement" aria-labelledby="h-declaratie">
  <div class="wrap" data-reveal>
    <p class="eyebrow eyebrow-gold">{{ $acasa['statement_eyebrow'] }}</p>
    <h2 id="h-declaratie">{{ $acasa['statement'] }}</h2>
    <ul class="facts">
      @if ($acasa['since'])<li><strong>{{ $acasa['since'] }}</strong><span>anul în care am pornit</span></li>@endif
      @if ($locations->isNotEmpty())<li><strong>{{ $locations->count() }}</strong><span>{{ $locations->count() === 1 ? 'gelaterie' : 'gelaterii' }} în {{ $org['city'] }}</span></li>@endif
      @if ($flavors->isNotEmpty())<li><strong>{{ $flavors->count() }}</strong><span>arome în catalog</span></li>@endif
    </ul>
  </div>
</section>

@if ($locations->isNotEmpty())
<section class="band locations-band" id="locatii" aria-labelledby="h-locatii" data-carousel>
  <h2 id="h-locatii" class="sr-only">Gelateriile noastre din {{ $org['city'] }}</h2>
  <div class="loc-pin">
  <div class="slides" tabindex="0" aria-label="Locații — derulați orizontal">
    @foreach ($locations as $l)
    <article class="slide loc" data-location="{{ $l->id }}" @if ($l->coordinates_verified && $l->latitude) data-lat="{{ $l->latitude }}" data-lng="{{ $l->longitude }}" @endif>
      <div class="duo">@foreach ($l->media->take(2) as $m)<x-picture :media="$m" sizes="(min-width: 900px) 22vw, 48vw" />@endforeach</div>
      <div class="split-copy" data-reveal>
        <p class="eyebrow eyebrow-gold">Locații · {{ $loop->iteration }} / {{ $loop->count }}</p>
        <h3><a href="/locatii/{{ $l->slug }}">{{ $l->name }}</a></h3>
        @if ($l->address)<p class="loc-address">{{ $l->address }}, {{ $l->city }}</p>@endif
        <p class="open open-{{ $l->open['state'] }}">{{ $l->open['label'] }}</p>
        <p class="loc-distance" hidden></p>
        <p class="loc-actions">
          @if ($l->maps_url)<a class="btn btn-primary" href="{{ $l->maps_url }}" rel="noopener" data-track="traseu" data-track-label="{{ $l->slug }}">Deschide traseul</a>@endif
          <a class="btn" href="/locatii/{{ $l->slug }}" data-track="alege_locatie" data-track-label="{{ $l->slug }}">Detalii</a>
        </p>
      </div>
    </article>
    @endforeach
  </div>
  <p class="carousel-nav"><button type="button" class="arrow" data-dir="-1" hidden aria-label="Locația anterioară">←</button><button type="button" class="arrow" data-dir="1" hidden aria-label="Locația următoare">→</button>
    <button type="button" class="btn" data-nearest hidden>Cea mai apropiată gelaterie</button> <a class="btn" href="/locatii" data-track="vezi_locatii">Toate locațiile</a></p>
  </div>
</section>
@endif

@if ($locations->isNotEmpty() && $flavors->isNotEmpty())
<section class="band today" id="azi" aria-labelledby="h-azi">
  <div class="wrap">
    <p class="eyebrow">Disponibilitate</p>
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

@if ($steps || $prodImage)
<section class="band production" id="productie" aria-labelledby="h-productie">
  <svg class="spatula-line" viewBox="0 0 1200 600" preserveAspectRatio="none" aria-hidden="true"><path d="M-20 80 C 260 -40, 420 260, 640 220 S 980 40, 1220 300 S 900 620, 560 560" pathLength="1"/></svg>
  <div class="wrap">
    <p class="eyebrow">Cum producem?</p>
    <h2 id="h-productie">De la laborator la cornet</h2>
    @if ($steps)@include('site.partials.sections', ['sections' => [$steps]])@endif
    <p><a class="btn btn-primary" href="/cum-producem">Cum producem</a></p>
  </div>
</section>
@endif

<section class="band split events" aria-labelledby="h-evenimente">
  <div class="split-copy" data-reveal>
    <p class="eyebrow eyebrow-gold">{{ $acasa['events_eyebrow'] }}</p>
    <h2 id="h-evenimente">Evenimente</h2>
    <p>{{ $acasa['events_text'] }}</p>
    <p><a class="btn btn-primary" href="/evenimente">Cere o ofertă</a></p>
  </div>
  @if ($eventsMedia->isNotEmpty())<div class="duo" data-reveal>@foreach ($eventsMedia->take(2) as $m)<x-picture :media="$m" sizes="(min-width: 900px) 30vw, 48vw" />@endforeach</div>@endif
</section>

@if ($page)<section class="band"><div class="wrap narrow prose">@include('site.partials.sections', ['sections' => $page['sections']])</div></section>@endif

@if ($faq)
<section class="band split faq-band" aria-labelledby="h-intrebari">
  <div class="split-copy" data-reveal><p class="eyebrow">Bine de știut</p><h2 id="h-intrebari">Întrebări frecvente</h2></div>
  <div class="faq" data-reveal>@foreach ($faq as $q)<details @if ($loop->first) open @endif><summary>{{ $q['q'] }}</summary><p>{{ $q['a'] }} <a href="{{ $q['href'] }}">{{ $q['link'] }}</a></p></details>@endforeach</div>
</section>
@endif

@if ($gallery && $gallery->items->isNotEmpty())
@php $strip = $gallery->items->sortBy('sort')->take(10); @endphp
<section class="gallery-band" aria-labelledby="h-galerie">
  <div class="gallery-head wrap"><div><p class="eyebrow">Galerie</p><h2 id="h-galerie">Din vitrină, direct în cornet</h2></div><a class="btn" href="/galerie">Vezi toată galeria</a></div>
  <div class="marquee photo-marquee"><div class="marquee-track">
    <div class="gallery-strip">@foreach ($strip as $it)<x-picture :media="$it->media" sizes="(min-width: 900px) 26vw, 62vw" />@endforeach</div>
    <div class="gallery-strip" aria-hidden="true">@foreach ($strip as $it)<x-picture :media="$it->media" alt="" sizes="(min-width: 900px) 26vw, 62vw" />@endforeach</div>
  </div></div>
</section>
@endif
@endsection
