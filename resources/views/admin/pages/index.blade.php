@extends('admin.layout')
@section('title', 'Pagini')
@section('actions')
@if (auth()->user()->allows('continut.editeaza'))<a class="btn primary" href="{{ route('admin.pages.create') }}">Adaugă pagină</a>@endif
@endsection
@section('content')
<form class="filters" method="get"><label class="sr-only" for="q">Caută</label><input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="Caută după titlu sau cale…"><button class="btn">Caută</button></form>
@if ($pages->isEmpty())
  <p class="empty">Nu există încă pagini. @if (auth()->user()->allows('continut.editeaza'))<a href="{{ route('admin.pages.create') }}">Adaugă prima pagină</a> sau folosiți importul de conținut.@endif</p>
@else
<div class="table-wrap"><table>
  <thead><tr><th>Titlu</th><th>Cale</th><th>Stare</th><th>Ultima versiune</th><th>Modificată</th><th><span class="sr-only">Acțiuni</span></th></tr></thead>
  <tbody>
  @foreach ($pages as $p)
    @php $pub = $p->published; $sch = $scheduled->get($p->id)?->sortBy('publish_at')->first(); @endphp
    <tr>
      <td data-label="Titlu"><a href="{{ route('admin.pages.edit', $p) }}">{{ $p->title }}</a></td>
      <td data-label="Cale"><code>{{ $p->path }}</code></td>
      <td data-label="Stare">
        @if ($pub)<span class="badge ok">publică (v{{ $pub->version }})</span>@else<span class="badge">nepublicată</span>@endif
        @if ($pub && $p->last_version > $pub->version)<span class="badge warn">ciornă mai nouă</span>@endif
        @if ($sch)<span class="badge info">programată {{ $sch->publish_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</span>@endif
        @if ($p->locally_edited)<span class="badge" title="Importul nu suprascrie această pagină">editată local</span>@endif
      </td>
      <td data-label="Ultima versiune">{{ $p->last_version ? 'v'.$p->last_version : '—' }}</td>
      <td data-label="Modificată">{{ $p->updated_at?->format('d.m.Y') }}</td>
      <td class="row-actions">@if ($pub)<a href="{{ url($p->path) }}" target="_blank" rel="noopener">Vezi pe site</a>@endif <a href="{{ route('admin.pages.edit', $p) }}">{{ auth()->user()->allows('continut.editeaza') ? 'Editează' : 'Deschide' }}</a></td>
    </tr>
  @endforeach
  </tbody>
</table></div>
{{ $pages->links('admin.partials.pagination') }}
@endif
@endsection
