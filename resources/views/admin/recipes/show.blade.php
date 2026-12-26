@extends('admin.layout')
@section('title', 'Fișă tehnologică — '.$recipe->name.' v'.$version->version)
@section('actions')
<button class="btn" onclick="window.print()">Tipărește fișa</button>
@if (auth()->user()->allows('retete.editeaza'))
  <form method="post" action="{{ route('admin.recipes.version', $recipe) }}">@csrf<button class="btn">Versiune nouă</button></form>
  @if ($version->status === 'ciorna')<form method="post" action="{{ route('admin.recipes.activate', $version) }}" data-confirm="Activați această versiune? Nu va mai putea fi modificată.">@csrf<button class="btn primary">Activează</button></form>@endif
@endif
@endsection
@section('content')
@php $um = $recipe->item->baseUnit->code; $draft = $version->status === 'ciorna' && auth()->user()->allows('retete.editeaza'); @endphp
<p class="no-print">Versiuni: @foreach ($recipe->versions->sortByDesc('version') as $v)<a href="{{ route('admin.recipes.show', [$recipe, 'v' => $v->version]) }}" @if ($v->id === $version->id) aria-current="true" style="font-weight:700" @endif>v{{ $v->version }} ({{ $v->status }})</a> @endforeach</p>
<div class="section">
  <dl class="meta"><dt>Produs</dt><dd>{{ $recipe->item->name }}</dd><dt>Stare</dt><dd>{{ $version->status }}</dd>
  <dt>Randament pe șarjă</dt><dd>{{ $version->yield_quantity }} {{ $um }}</dd><dt>Pierdere estimată</dt><dd>{{ $version->expected_loss }} {{ $um }}</dd>
  <dt>Porție</dt><dd>{{ $version->portion_quantity ? $version->portion_quantity.' '.$um : '—' }}</dd>
  <dt>Alergeni</dt><dd>{{ $version->allergens ? implode(', ', $version->allergens) : '— nedeclarați —' }}</dd></dl>
</div>
<form class="filters no-print" method="get"><input type="hidden" name="v" value="{{ $version->version }}">
  <label>Recalculează pentru ({{ $um }}) <input name="cantitate" value="{{ request('cantitate', $version->yield_quantity) }}" inputmode="decimal"></label><button class="btn">Recalculează</button></form>
@if ($scaleError)<p class="flash err">{{ $scaleError }}</p>@endif
@if ($scaled)
<div class="table-wrap"><table><thead><tr><th>Ingredient</th><th class="num">Cantitate</th><th>UM</th><th class="num">Cost estimat (lei)</th>@if ($draft)<th></th>@endif</tr></thead><tbody>
@forelse ($scaled['linii'] as $i => $l)<tr><td>{{ $l['articol'] }}</td><td class="num">{{ $l['cantitate'] }}</td><td>{{ $l['unitate'] }}</td><td class="num">{{ $l['cost_estimat'] ?? 'fără stoc' }}</td>
@if ($draft)<td><form method="post" action="{{ route('admin.recipes.ingredient.remove', [$version, $version->ingredients[$i]->id]) }}">@csrf @method('delete')<button class="btn link danger">Elimină</button></form></td>@endif</tr>
@empty<tr><td colspan="5">Niciun ingredient.</td></tr>@endforelse
</tbody></table></div>
<div class="cards" style="margin-top:12px">
  <div class="card"><h3>Cost șarjă ({{ $scaled['cantitate'] }} {{ $um }})</h3><p class="big">{{ $scaled['cost_sarja'] ?? '—' }}</p></div>
  <div class="card"><h3>Cost / {{ $um }}</h3><p class="big">{{ $scaled['cost_unitar'] ? number_format((float) $scaled['cost_unitar'], 2, ',', '.') : '—' }}</p></div>
  <div class="card"><h3>Cost / porție</h3><p class="big">{{ $scaled['cost_portie'] ?? '—' }}</p></div>
</div>
<p class="hint">Costuri ESTIMATE din media loturilor aflate în stoc{{ $scaled['cost_complet'] ? '' : ' — incomplete: unele ingrediente nu au stoc cu cost' }}. Costul real se fixează pe fișa de producție, din loturile consumate.</p>
@endif
@if ($version->steps)<div class="section"><h2>Pași de lucru (intern)</h2><p style="white-space:pre-line">{{ $version->steps }}</p></div>@endif
@if ($draft)
<form method="post" action="{{ route('admin.recipes.ingredient.add', $version) }}" class="filters no-print">@csrf
  <label>Ingredient <select name="item_id" required>@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}@if (isset($subrecipes[$i->id])) (subrețetă)@endif</option>@endforeach</select></label>
  <label>Cantitate pe șarjă <input name="quantity" inputmode="decimal" required size="8"></label>
  <label>UM <select name="unit_id">@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select></label>
  <button class="btn">Adaugă ingredient</button>
</form>
<form method="post" action="{{ route('admin.recipes.update', $version) }}" class="form no-print">@csrf @method('put')
  <h2>Date versiune</h2>
  <div class="field"><label>Randament pe șarjă ({{ $um }})</label><input name="yield_quantity" value="{{ old('yield_quantity', $version->yield_quantity) }}" required></div>
  <div class="field"><label>Pierdere estimată ({{ $um }})</label><input name="expected_loss" value="{{ old('expected_loss', $version->expected_loss) }}"></div>
  <div class="field"><label>Mărime porție ({{ $um }})</label><input name="portion_quantity" value="{{ old('portion_quantity', $version->portion_quantity) }}"></div>
  <div class="field"><label>Alergeni (separați prin virgulă)</label><input name="allergens" value="{{ old('allergens', implode(', ', $version->allergens ?? [])) }}"></div>
  <div class="field"><label>Pași de lucru (intern)</label><textarea name="steps" rows="6">{{ old('steps', $version->steps) }}</textarea></div>
  <button class="btn primary">Salvează</button>
</form>
@endif
@endsection
