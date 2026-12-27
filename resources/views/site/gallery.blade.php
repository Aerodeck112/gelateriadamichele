@extends('site.layout')
@section('pagehero')<h1>Galerie</h1>@endsection
@section('content')
<div class="wrap page">
  @if ($page)<div class="prose narrow">@include('site.partials.sections', ['sections' => $page['sections']])</div>@endif
  @forelse ($galleries as $g)
    @if ($galleries->count() > 1)<h2>{{ $g->title }}</h2>@endif
    <ul class="gallery" data-lightbox>
      @foreach ($g->items->sortBy('sort') as $it)
      <li><a href="{{ \App\Domain\Content\Services\MediaService::url($it->media->path) }}" data-caption="{{ $it->caption ?? $it->media->caption }}" aria-label="Mărește fotografia {{ $loop->iteration }}{{ ($it->media->alt ?? '') !== '' ? ': '.$it->media->alt : '' }}"><x-picture :media="$it->media" :priority="$loop->parent->first && $loop->index < 2" sizes="(min-width: 900px) 33vw, 50vw" /></a></li>
      @endforeach
    </ul>
  @empty<p>Galeria este în curs de actualizare.</p>@endforelse
</div>
<dialog class="lightbox" aria-label="Imagine mărită"><button type="button" class="lb-close" aria-label="Închide">×</button><button type="button" class="lb-prev" aria-label="Imaginea anterioară">‹</button><figure><img alt=""><figcaption></figcaption></figure><button type="button" class="lb-next" aria-label="Imaginea următoare">›</button></dialog>
@endsection
