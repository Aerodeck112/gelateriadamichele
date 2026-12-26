@extends('admin.layout')
@section('title', 'Stoc curent')
@section('content')
<form class="filters" method="get">
  <label>Gestiune <select name="warehouse"><option value="">Toate</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse') == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></label>
  <label>Articol <input type="search" name="q" value="{{ request('q') }}"></label><button class="btn">Filtrează</button>
</form>
@if ($rows->isEmpty())
<p class="empty">Nu există stoc. Stocul apare după confirmarea primei recepții.</p>
@else
<div class="table-wrap"><table>
<thead><tr><th>Gestiune</th><th>Articol</th><th>Lot</th><th>Expiră</th><th class="num">Cantitate</th><th>UM</th><th class="num">Cost unitar</th><th>Atenționări</th></tr></thead>
<tbody>@foreach ($rows as $r)
@php $exp = $r->expires_on ? \Illuminate\Support\Carbon::parse($r->expires_on) : null; @endphp
<tr>
  <td>{{ $r->wh }}</td><td><a href="{{ route('admin.stock.ledger', $r->item_id) }}">{{ $r->name }}</a></td><td>{{ $r->lot }}</td><td>{{ $exp?->format('d.m.Y') ?? '—' }}</td>
  <td class="num">{{ $r->quantity }}</td><td>{{ $r->um }}</td><td class="num">{{ $r->unit_cost }}</td>
  <td>
    @if ($exp && $exp->isPast())<span class="badge bad">Expirat</span>@elseif ($exp && $exp->diffInDays(now(), true) <= 7)<span class="badge warn">Expiră în curând</span>@endif
    @if ($r->min_stock !== null && $totals[$r->item_id] < $r->min_stock)<span class="badge warn">Sub pragul minim</span>@endif
  </td>
</tr>@endforeach</tbody></table></div>
@endif
@endsection
