@extends('admin.layout')
@section('title', 'Fișă de producție '.$order->number)
@section('actions')<button class="btn" onclick="window.print()">Tipărește</button>@endsection
@section('content')
@php $um = $order->item->baseUnit->code; $draft = $order->status === 'ciorna'; @endphp
<div class="section"><dl class="meta">
  <dt>Produs</dt><dd>{{ $order->item->name }}</dd><dt>Gestiune</dt><dd>{{ $order->warehouse->code }}</dd><dt>Data</dt><dd>{{ $order->production_date->format('d.m.Y') }}</dd>
  <dt>Stare</dt><dd>{{ $order->status }}</dd><dt>Planificat</dt><dd>{{ $order->planned_quantity }} {{ $um }}</dd>
  @unless ($draft)<dt>Realizat</dt><dd>{{ $order->actual_quantity }} {{ $um }}</dd><dt>Pierdere</dt><dd>{{ $order->loss_quantity ?? 0 }} {{ $um }}</dd>
  <dt>Lot rezultat</dt><dd>{{ $order->lot_code }}@if ($order->expires_on) · expiră {{ $order->expires_on->format('d.m.Y') }}@endif</dd>
  <dt>Cost materiale</dt><dd>{{ $order->total_cost }} lei · {{ $order->unit_cost }} lei/{{ $um }}</dd>@endunless
</dl></div>
<h2>Loturi consumate</h2>
<div class="table-wrap"><table><thead><tr><th>Ingredient</th><th>Lot</th><th>Expiră</th><th class="num">Cantitate</th><th>UM</th>@if ($draft)<th></th>@endif</tr></thead><tbody>
@forelse ($order->consumptions as $c)<tr><td>{{ $c->item->name }}</td><td>{{ $c->lot->code }}</td>
<td>{{ $c->lot->expires_on?->format('d.m.Y') ?? '—' }} @if ($c->lot->expires_on?->isPast())<span class="badge bad">Expirat</span>@elseif ($c->lot->expires_on && $c->lot->expires_on->diffInDays(now(), true) <= 7)<span class="badge warn">Expiră în curând</span>@endif</td>
<td class="num">{{ $c->quantity }}</td><td>{{ $c->item->baseUnit->code }}</td>
@if ($draft)<td><form method="post" action="{{ route('admin.production.update', $order) }}">@csrf @method('put')<input type="hidden" name="remove" value="{{ $c->id }}"><button class="btn link danger">Elimină</button></form></td>@endif</tr>
@empty<tr><td colspan="6">Niciun lot.</td></tr>@endforelse</tbody></table></div>
@if ($draft && auth()->user()->allows('productie.editeaza'))
<form method="post" action="{{ route('admin.production.update', $order) }}" class="filters no-print">@csrf @method('put')
  <label>Adaugă lot <select name="add_lot_id">@foreach ($stock as $s)<option value="{{ $s->lot_id }}">{{ $s->item_name }} · {{ $s->lot_code }} · {{ rtrim(rtrim($s->quantity, '0'), '.') }}</option>@endforeach</select></label>
  <label>Cantitate <input name="add_quantity" inputmode="decimal" size="8"></label><button class="btn">Adaugă</button>
</form>
<form method="post" action="{{ route('admin.production.update', $order) }}" class="form no-print">@csrf @method('put')
  <h2>Rezultat</h2>
  <div class="field"><label>Cantitate reală obținută ({{ $um }})</label><input name="actual_quantity" value="{{ old('actual_quantity', $order->actual_quantity) }}" inputmode="decimal" required></div>
  <div class="field"><label>Pierdere ({{ $um }})</label><input name="loss_quantity" value="{{ old('loss_quantity', $order->loss_quantity) }}" inputmode="decimal"></div>
  <div class="field"><label>Cod lot rezultat</label><input name="lot_code" value="{{ old('lot_code', $order->lot_code) }}"><p class="hint">Gol = se generează automat.</p></div>
  <div class="field"><label>Expiră la</label><input type="date" name="expires_on" value="{{ old('expires_on', $order->expires_on?->toDateString()) }}"></div>
  <button class="btn primary">Salvează</button>
</form>
@if ($order->actual_quantity && auth()->user()->allows('productie.confirma'))
<form method="post" action="{{ route('admin.production.confirm', $order) }}" class="form-actions no-print" data-confirm="Validați fișa? Ingredientele se scad și produsul finit se încarcă în stoc.">@csrf<button class="btn primary">Validează fișa</button></form>
@endif
@endif
@if ($order->status === 'confirmat')
<div class="section"><h2>Trasabilitate</h2>
<p><strong>Înapoi:</strong> @foreach ($trace['ingrediente'] as $t){{ $t['articol'] }} — lot {{ $t['sursa']['lot'] }} ({{ $t['cantitate'] }})@if (!$loop->last); @endif @endforeach</p>
<p><strong>Înainte:</strong> @forelse ($forward['miscari'] as $m){{ $m['gestiune'] }} · {{ $m['fel'] }}: {{ $m['cantitate'] }}@if (!$loop->last); @endif @empty — @endforelse</p></div>
@if (auth()->user()->allows('stoc.storneaza'))
<form method="post" action="{{ route('admin.production.reverse', $order) }}" class="filters no-print" data-confirm="Stornați fișa?">@csrf<label>Motivul stornării <input name="reason" required minlength="3"></label><button class="btn danger">Stornează</button></form>
@endif
@endif
@endsection
