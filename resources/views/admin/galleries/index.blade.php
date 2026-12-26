@extends('admin.layout')
@section('title', 'Galerii')
@section('content')
@php $can = auth()->user()->allows('continut.editeaza'); @endphp
@if ($galleries->isEmpty())
  <p class="empty">Nu există încă nicio galerie.</p>
@else
<div class="table-wrap"><table>
  <thead><tr><th>Titlu</th><th>Identificator</th><th class="num">Fotografii</th><th class="num">Ordine</th><th><span class="sr-only">Acțiuni</span></th></tr></thead>
  <tbody>@foreach ($galleries as $g)
    <tr><td data-label="Titlu"><a href="{{ route('admin.galleries.show', $g) }}">{{ $g->title }}</a></td><td data-label="Identificator"><code>{{ $g->slug }}</code></td>
      <td class="num" data-label="Fotografii">{{ $g->items_count }}</td><td class="num" data-label="Ordine">{{ $g->sort }}</td>
      <td class="row-actions"><a href="{{ route('admin.galleries.show', $g) }}">{{ $can ? 'Fotografii și ordine' : 'Deschide' }}</a></td></tr>
  @endforeach</tbody>
</table></div>
@endif
@if ($can)
<form method="post" action="{{ route('admin.galleries.store') }}" class="form" style="margin-top:16px">@csrf
  <h2>Galerie nouă</h2>
  <div class="field @error('title') has-error @enderror"><label for="title">Titlu <span aria-hidden="true">*</span></label><input id="title" name="title" value="{{ old('title') }}" required maxlength="255">@error('title')<p class="error">{{ $message }}</p>@enderror</div>
  <div class="field @error('slug') has-error @enderror"><label for="slug">Identificator</label><input id="slug" name="slug" value="{{ old('slug') }}" maxlength="120">
    <p class="hint">Opțional; dacă rămâne gol, se formează din titlu.</p>@error('slug')<p class="error">{{ $message }}</p>@enderror</div>
  <div class="form-actions"><button class="btn primary">Creează galeria</button></div>
</form>
@endif
<p class="hint">Fotografiile fiecărei locații se administrează din <a href="{{ route('admin.crud.index', 'locatii') }}">Locații</a> → „Fotografii”.</p>
@endsection
