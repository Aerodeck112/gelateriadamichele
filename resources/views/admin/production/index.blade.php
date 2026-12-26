@extends('admin.layout')
@section('title', 'Producție')
@section('content')
@if (auth()->user()->allows('productie.editeaza'))
  @if ($versions->isEmpty())<p class="empty">Nu există rețete cu versiune activă. Activați o versiune în Rețetar pentru a deschide o fișă de producție.</p>
  @else
  <form method="post" action="{{ route('admin.production.store') }}" class="filters">@csrf
    <label>Rețetă <select name="recipe_version_id" required>@foreach ($versions as $v)<option value="{{ $v->id }}">{{ $v->recipe->name }} v{{ $v->version }} ({{ $v->recipe->item->baseUnit->code }})</option>@endforeach</select></label>
    <label>Gestiune <select name="warehouse_id" required>@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }}</option>@endforeach</select></label>
    <label>Cantitate planificată <input name="planned_quantity" inputmode="decimal" required size="8" value="{{ old('planned_quantity') }}"></label>
    <label>Data <input type="date" name="production_date" value="{{ now()->toDateString() }}" required></label>
    <button class="btn primary">Deschide fișă</button>
  </form>
  @endif
@endif
@if ($orders->isEmpty())<p class="empty">Nicio fișă de producție.</p>@else
<div class="table-wrap"><table><thead><tr><th>Fișă</th><th>Data</th><th>Produs</th><th>Gestiune</th><th class="num">Planificat</th><th class="num">Realizat</th><th class="num">Cost / unitate</th><th>Stare</th></tr></thead><tbody>
@foreach ($orders as $o)<tr><td><a href="{{ route('admin.production.show', $o) }}">{{ $o->number }}</a></td><td>{{ $o->production_date->format('d.m.Y') }}</td><td>{{ $o->item->name }}</td><td>{{ $o->warehouse->code }}</td>
<td class="num">{{ $o->planned_quantity }}</td><td class="num">{{ $o->actual_quantity ?? '—' }}</td><td class="num">{{ $o->unit_cost ?? '—' }}</td><td><span class="badge {{ ['ciorna' => 'warn', 'confirmat' => 'ok', 'stornat' => 'bad'][$o->status] }}">{{ $o->status }}</span></td></tr>@endforeach
</tbody></table></div>{{ $orders->links('admin.partials.pagination') }}@endif
@endsection
