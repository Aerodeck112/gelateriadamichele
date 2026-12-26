@extends('admin.layout')
@section('title', 'Galerie: '.$gallery->title)
@section('actions')<a class="btn" href="{{ route('admin.galleries.index') }}">Toate galeriile</a> <a class="btn" href="{{ url('/galerie') }}" target="_blank" rel="noopener">Vezi pe site</a>@endsection
@section('content')
@if ($canEdit)
<form method="post" action="{{ route('admin.galleries.update', $gallery) }}" class="section">@csrf @method('put')
  <div class="filters">
    <label for="title">Titlu <input id="title" name="title" value="{{ old('title', $gallery->title) }}" required maxlength="255"></label>
    <label for="sort">Ordinea galeriei pe site <input id="sort" type="number" min="0" name="sort" value="{{ old('sort', $gallery->sort) }}" required></label>
    <button class="btn">Salvează</button>
  </div>
</form>
<form method="post" action="{{ route('admin.galleries.items.add', $gallery) }}" class="section">@csrf
  <h2>Adaugă fotografii</h2>
  @include('admin.partials.media-picker', ['name' => 'media_ids', 'value' => old('media_ids'), 'id' => 'media_ids', 'kind' => 'imagini', 'multi' => true])
  @error('media_ids')<p class="error">{{ $message }}</p>@enderror
  <p><button class="btn primary">Adaugă în galerie</button></p>
</form>
@endif
<h2>Fotografii ({{ $items->count() }})</h2>
@if ($items->isEmpty())<p class="empty">Galeria este goală.</p>@else
<ol class="sortable">
  @foreach ($items as $n => $it)
  <li id="f{{ $it->id }}">
    <span class="sortable-thumb">@if ($it->media?->thumbUrl())<img src="{{ $it->media->thumbUrl() }}" alt="{{ $it->media->alt }}" loading="lazy">@endif</span>
    <div class="sortable-body">
      <p><a href="{{ route('admin.media.edit', $it->media_id) }}">#{{ $it->media_id }}</a> · {{ $it->media?->alt ?: ($it->media?->original_name ?? 'fișier lipsă') }}
        @if ($it->media && ! $it->media->alt)<span class="badge warn">fără text alternativ</span>@endif</p>
      @if ($canEdit)
      <form method="post" action="{{ route('admin.galleries.items.update', [$gallery, $it]) }}" class="filters">@csrf @method('put')
        <label for="cap{{ $it->id }}">Legendă <input id="cap{{ $it->id }}" name="caption" value="{{ $it->caption }}" maxlength="500"></label>
        <button class="btn">Salvează legenda</button>
        <button class="btn" name="op" value="up" @disabled($n === 0) aria-label="Mută fotografia {{ $n + 1 }} mai sus">↑ Sus</button>
        <button class="btn" name="op" value="down" @disabled($n === $items->count() - 1) aria-label="Mută fotografia {{ $n + 1 }} mai jos">↓ Jos</button>
      </form>
      <form method="post" action="{{ route('admin.galleries.items.remove', [$gallery, $it]) }}" data-confirm="Scoateți fotografia din galerie?">@csrf @method('delete')<button class="btn link danger">Scoate din galerie</button></form>
      @elseif ($it->caption)<p class="hint">{{ $it->caption }}</p>@endif
    </div>
  </li>
  @endforeach
</ol>
@endif
@if ($canEdit)
<form method="post" action="{{ route('admin.galleries.destroy', $gallery) }}" data-confirm="Ștergeți galeria „{{ $gallery->title }}”? Fotografiile rămân în biblioteca media." style="margin-top:24px">@csrf @method('delete')<button class="btn danger">Șterge galeria</button></form>
@endif
@endsection
