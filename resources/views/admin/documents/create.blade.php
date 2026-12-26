@extends('admin.layout')
@section('title', $label.' — document nou')
@section('content')
<form method="post" action="{{ route('admin.documents.store') }}" class="form wide">
  @csrf <input type="hidden" name="type" value="{{ $type }}">
  <div class="filters">
    <label>Gestiune{{ $type === 'transfer' ? ' sursă' : '' }} <select name="warehouse_id" required>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></label>
    @if ($type === 'transfer')<label>Gestiune destinație <select name="dest_warehouse_id" required>@foreach ($allWarehouses as $w)<option value="{{ $w->id }}" @selected(old('dest_warehouse_id') == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></label>@endif
    @if (in_array($type, ['receptie', 'retur']))<label>Furnizor <select name="supplier_id"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></label>@endif
    <label>Data <input type="date" name="doc_date" value="{{ old('doc_date', now()->toDateString()) }}" required></label>
    <label>Observații <input name="reason" value="{{ old('reason') }}" maxlength="255"></label>
  </div>
  @if ($type !== 'receptie' && $stock->isEmpty())<p class="empty">Nu există stoc în gestiunile la care aveți acces.</p>@endif
  <div class="table-wrap"><table>
    <thead><tr>
      @if ($type === 'receptie')<th>Articol</th><th>Cantitate</th><th>Unitate</th><th>Cost / unitate (lei)</th><th>Cod lot</th><th>Expiră la</th>
      @else<th>Lot din stoc (ordinea expirării)</th><th>{{ $type === 'inventar' ? 'Cantitate numărată' : 'Cantitate' }} (unitate de bază)</th>@endif
      <th></th>
    </tr></thead>
    <tbody id="lines">
      @foreach (old('lines', [[]]) as $i => $l)
        @include('admin.documents.line', ['i' => $i, 'l' => $l])
      @endforeach
    </tbody>
  </table></div>
  <template id="line-tpl">@include('admin.documents.line', ['i' => '__i__', 'l' => []])</template>
  <p><button type="button" class="btn" data-add-row="line-tpl" data-target="lines">+ Adaugă linie</button></p>
  @if ($type === 'inventar')<p class="hint">Introduceți cantitatea găsită la numărătoare. La confirmare se înregistrează doar diferența față de sold.</p>@endif
  <div class="form-actions"><button class="btn primary">Salvează ciorna</button> <a class="btn" href="{{ route('admin.documents.index') }}">Renunță</a></div>
</form>
@endsection
