@extends('admin.layout')
@section('title', 'Fișă de magazie — '.$item->name)
@section('actions')<button class="btn" onclick="window.print()">Tipărește</button>@endsection
@section('content')
<form class="filters" method="get"><label>Gestiune <select name="warehouse"><option value="">Toate (la care aveți acces)</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse') == $w->id)>{{ $w->code }}</option>@endforeach</select></label><button class="btn">Filtrează</button></form>
@if ($movements->isEmpty())<p class="empty">Nicio mișcare pentru acest articol.</p>@else
@php $run = \App\Support\Dec::of(0); @endphp
<div class="table-wrap"><table>
<thead><tr><th>Moment</th><th>Document</th><th>Fel</th><th>Lot</th><th class="num">Intrare</th><th class="num">Ieșire</th><th class="num">Sold ({{ $item->baseUnit->code }})</th></tr></thead>
<tbody>@foreach ($movements as $m)
@php $run = $run->plus($m->quantity); @endphp
<tr><td>{{ $m->moved_at->format('d.m.Y H:i') }}</td><td><a href="{{ route('admin.documents.show', $m->stock_document_id) }}">{{ $m->document->number }}</a></td><td>{{ $m->kind }}</td><td>{{ $m->lot->code }}</td>
<td class="num">{{ $m->quantity > 0 ? $m->quantity : '' }}</td><td class="num">{{ $m->quantity < 0 ? ltrim($m->quantity, '-') : '' }}</td><td class="num">{{ \App\Support\Dec::qty($run) }}</td></tr>
@endforeach</tbody></table></div>
@endif
@endsection
