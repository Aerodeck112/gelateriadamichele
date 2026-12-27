@extends('site.layout')
@php
  $l = $location; $jsonLd = array_filter([\App\Domain\Content\Services\StructuredData::shop($l)]);
  $days = [1 => 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă', 'Duminică'];
  $descriptionDefault = 'Gelateria da Michele — '.$l->name.($l->address ? ', '.$l->address : '').', '.$l->city.'. Program, acces și traseu.';
@endphp
@section('pagehero')<h1>Gelateria da Michele — {{ $l->name }}</h1><p class="open open-{{ $l->open['state'] }}">{{ $l->open['label'] }}</p>@endsection
@section('content')
<article class="wrap page location-page" data-location="{{ $l->id }}">
  <div class="location-cols">
    <div>
      @if ($l->address)<h2>Adresă</h2><p>{{ $l->address }}, {{ $l->city }}</p>@endif
      @if ($l->landmarks)<h2>Repere</h2><p>{{ $l->landmarks }}</p>@endif
      @if ($l->access_notes)<h2>Acces</h2><p>{{ $l->access_notes }}</p>@endif
      <h2>Program</h2>
      @if ($l->schedule_confirmed && $l->hours->isNotEmpty())
        <table class="hours"><tbody>@foreach ($days as $n => $d)@php $h = $l->hours->firstWhere('weekday', $n); @endphp<tr><th scope="row">{{ $d }}</th><td>{{ !$h || $h->closed ? 'Închis' : substr($h->opens, 0, 5).' – '.substr($h->closes, 0, 5) }}</td></tr>@endforeach</tbody></table>
      @else<p>Programul acestui punct este în curs de confirmare. Vă rugăm verificați înainte de vizită@if ($l->phone || $org['phone']) la <a href="tel:{{ preg_replace('/[^+\d]/', '', $l->phone ?: $org['phone']) }}" data-track="apel">{{ $l->phone ?: $org['phone'] }}</a>@endif.</p>@endif
      @if ($l->season_start && $l->season_end)<p>Punct sezonier: deschis între {{ $l->season_start->translatedFormat('j F') }} și {{ $l->season_end->translatedFormat('j F') }}.</p>@endif
      @php $upcoming = $l->exceptions->filter(fn ($e) => $e->date->isToday() || $e->date->isFuture())->sortBy('date'); @endphp
      @if ($upcoming->isNotEmpty())<h3>Program special</h3><ul>@foreach ($upcoming as $e)<li>{{ $e->date->translatedFormat('j F Y') }}: {{ $e->closed ? 'închis' : substr($e->opens, 0, 5).' – '.substr($e->closes, 0, 5) }}@if ($e->note) — {{ $e->note }}@endif</li>@endforeach</ul>@endif
      <h2>Contact</h2>
      <p>@if ($l->phone)<a href="tel:{{ preg_replace('/[^+\d]/', '', $l->phone) }}" data-track="apel">{{ $l->phone }}</a><br>@endif
      @if ($l->email ?: $org['email'])<a href="mailto:{{ $l->email ?: $org['email'] }}">{{ $l->email ?: $org['email'] }}</a>@endif</p>
      <p class="loc-actions">@if ($l->maps_url)<a class="btn btn-primary" href="{{ $l->maps_url }}" rel="noopener" data-track="traseu" data-track-label="{{ $l->slug }}">Deschide traseul</a>@endif
      @if ($l->review_url)<a class="btn" href="{{ $l->review_url }}" rel="noopener">Lasă o recenzie</a>@endif</p>
    </div>
    <div>
      @foreach ($l->media as $m)<figure class="figure"><x-picture :media="$m" :priority="$loop->first" sizes="(min-width: 900px) 520px, 100vw" />@if ($m->caption)<figcaption>{{ $m->caption }}</figcaption>@endif</figure>@endforeach
      <h2>Ce găsești azi?</h2>
      @if ($today['fresh'])<p class="today-note">Actualizat azi la {{ $today['updated_at']->format('H:i') }}</p>@else<p class="today-note">Lista de azi nu a fost încă publicată. Acestea sunt aromele din catalog; disponibilitatea se confirmă la gelaterie.</p>@endif
      <ul class="flavor-list">@foreach ($today['flavors'] as $f)<li style="--chip: {{ $f->color }}">{{ $f->name }}</li>@endforeach</ul>
    </div>
  </div>
</article>
@endsection
