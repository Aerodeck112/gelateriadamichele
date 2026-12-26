{{-- Fragment încărcat de selectorul media (admin.js). --}}
<form class="filters" data-picker-search action="{{ route('admin.media.picker') }}">
  <input type="hidden" name="tip" value="{{ request('tip') }}">
  <label>Caută <input type="search" name="q" value="{{ request('q') }}"></label><button class="btn">Caută</button>
</form>
@if ($items->isEmpty())
  <p class="empty">Niciun fișier potrivit. Încărcați fișiere din ecranul <a href="{{ route('admin.media.index') }}" target="_blank" rel="noopener">Media</a>.</p>
@else
<ul class="pick-grid">
  @foreach ($items as $m)
  <li><button type="button" data-pick="{{ $m->id }}" data-thumb="{{ $m->thumbUrl() }}" data-label="#{{ $m->id }} · {{ $m->alt ?: $m->original_name }}">
    @if ($m->thumbUrl())<img src="{{ $m->thumbUrl() }}" alt="" loading="lazy">@else<span class="file-type">{{ strtoupper(pathinfo($m->path, PATHINFO_EXTENSION)) }}</span>@endif
    <span>#{{ $m->id }} {{ \Illuminate\Support\Str::limit($m->alt ?: $m->original_name, 40) }}</span></button></li>
  @endforeach
</ul>
<p class="pagination">
  @if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}" data-picker-page>‹ Înapoi</a>@endif
  <span>Pagina {{ $items->currentPage() }} din {{ $items->lastPage() }}</span>
  @if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}" data-picker-page>Înainte ›</a>@endif
</p>
@endif
