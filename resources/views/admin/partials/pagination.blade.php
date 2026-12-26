@if ($paginator->hasPages())
<nav class="pagination" aria-label="Paginare">
  @if ($paginator->onFirstPage())<span>‹ Înapoi</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Înapoi</a>@endif
  <span>Pagina {{ $paginator->currentPage() }} din {{ $paginator->lastPage() }}</span>
  @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">Înainte ›</a>@else<span>Înainte ›</span>@endif
</nav>
@endif
