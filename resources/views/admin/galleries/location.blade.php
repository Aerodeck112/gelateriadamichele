@extends('admin.layout')
@section('title', 'Fotografii — '.$location->name)
@section('actions')<a class="btn" href="{{ route('admin.crud.index', 'locatii') }}">Locații</a>
@if ($location->public_status === 'publicat')<a class="btn" href="{{ url('/locatii/'.$location->slug) }}" target="_blank" rel="noopener">Vezi pe site</a>@endif @endsection
@section('content')
@if ($canEdit)
<form method="post" action="{{ route('admin.locations.photos.add', $location) }}" class="section">@csrf
  <h2>Adaugă fotografii</h2>
  @include('admin.partials.media-picker', ['name' => 'media_ids', 'value' => old('media_ids'), 'id' => 'media_ids', 'kind' => 'imagini', 'multi' => true])
  @error('media_ids')<p class="error">{{ $message }}</p>@enderror
  <p class="hint">Folosiți numai fotografii reale ale acestei locații. Prima fotografie este cea principală.</p>
  <p><button class="btn primary">Adaugă la locație</button></p>
</form>
@endif
<h2>Fotografii ({{ $rows->count() }})</h2>
@if ($rows->isEmpty())<p class="empty">Locația nu are încă fotografii.</p>@else
<ol class="sortable">
  @foreach ($rows as $n => $r)@php $m = $media->get($r->media_id); @endphp
  <li>
    <span class="sortable-thumb">@if ($m?->thumbUrl())<img src="{{ $m->thumbUrl() }}" alt="{{ $m->alt }}" loading="lazy">@endif</span>
    <div class="sortable-body">
      <p><a href="{{ route('admin.media.edit', $r->media_id) }}">#{{ $r->media_id }}</a> · {{ $m?->alt ?: ($m?->original_name ?? 'fișier lipsă') }}
        @if ($n === 0)<span class="badge ok">principală</span>@endif @if ($m && ! $m->alt)<span class="badge warn">fără text alternativ</span>@endif</p>
      @if ($canEdit)
      <form method="post" action="{{ route('admin.locations.photos.update', [$location, $r->id]) }}" class="filters">@csrf
        <button class="btn" name="op" value="up" @disabled($n === 0) aria-label="Mută fotografia {{ $n + 1 }} mai sus">↑ Sus</button>
        <button class="btn" name="op" value="down" @disabled($n === $rows->count() - 1) aria-label="Mută fotografia {{ $n + 1 }} mai jos">↓ Jos</button>
        <button class="btn danger" name="op" value="remove" aria-label="Scoate fotografia {{ $n + 1 }}">Scoate</button>
      </form>
      @endif
    </div>
  </li>
  @endforeach
</ol>
@endif
@endsection
