@extends('admin.layout')
@section('title', 'Media')
@section('content')
@php $can = auth()->user()->allows('media.editeaza'); @endphp
@if ($can)
<form method="post" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="section">@csrf
  <h2>Încarcă fișiere</h2>
  <div class="filters">
    <label for="files">Fișiere (se pot alege mai multe) <input id="files" type="file" name="files[]" multiple required accept="image/jpeg,image/png,image/webp,image/gif,image/avif,image/svg+xml,application/pdf,video/mp4,video/webm"></label>
    <button class="btn primary">Încarcă</button>
  </div>
  <p class="hint">Imagini JPEG, PNG, WebP, GIF, AVIF, SVG, documente PDF și video MP4 / WebM, cel mult {{ rtrim(rtrim(number_format($maxKb / 1024, 1, ',', ''), '0'), ',') }} MB pe fișier. Tipul se verifică după conținutul fișierului, nu după extensie. Originalul se păstrează neschimbat; variantele pentru site se generează automat.</p>
</form>
@endif
<form class="filters" method="get">
  <label>Caută <input type="search" name="q" value="{{ request('q') }}" placeholder="text alternativ, nume, număr"></label>
  <label>Tip <select name="tip"><option value="">Toate</option>
    @foreach (['imagini' => 'Imagini', 'video' => 'Video', 'fara-alt' => 'Imagini fără text alternativ'] as $k => $l)<option value="{{ $k }}" @selected(request('tip') === $k)>{{ $l }}</option>@endforeach</select></label>
  <button class="btn">Filtrează</button>
</form>
@if ($items->isEmpty())
  <p class="empty">Niciun fișier @if (request('q') || request('tip')) pentru filtrul ales @else în bibliotecă@endif.</p>
@else
<div class="media-grid">
  @foreach ($items as $m)
  <figure>
    <a href="{{ route('admin.media.edit', $m) }}">
      @if ($m->thumbUrl())<img src="{{ $m->thumbUrl() }}" alt="{{ $m->alt }}" loading="lazy" style="object-position: {{ $m->focal_x * 100 }}% {{ $m->focal_y * 100 }}%">
      @else<span class="file-type">{{ strtoupper(pathinfo($m->path, PATHINFO_EXTENSION)) }}</span>@endif
    </a>
    <figcaption>#{{ $m->id }} · {{ \Illuminate\Support\Str::limit($m->alt ?: $m->original_name, 48) }}
      @if ($m->isImage() && ($m->needs_review || ! $m->alt))<br><span class="badge warn">fără text alternativ</span>@endif</figcaption>
  </figure>
  @endforeach
</div>
{{ $items->links('admin.partials.pagination') }}
@endif
@endsection
