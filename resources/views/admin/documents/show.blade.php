@extends('admin.layout')
@section('title', ($types[$doc->type][0] ?? $doc->type).' '.$doc->number)
@section('actions')<button class="btn no-print" onclick="window.print()">Tipărește</button>@endsection
@section('content')
<div class="section">
  <dl class="meta">
    <dt>Stare</dt><dd>@include('admin.documents.status')</dd>
    <dt>Data</dt><dd>{{ $doc->doc_date->format('d.m.Y') }}</dd>
    <dt>Gestiune</dt><dd>{{ $doc->warehouse->code }} · {{ $doc->warehouse->name }}@if ($doc->destWarehouse) → {{ $doc->destWarehouse->code }} · {{ $doc->destWarehouse->name }}@endif</dd>
    @if ($doc->reason)<dt>Observații / motiv</dt><dd>{{ $doc->reason }}</dd>@endif
    @if ($doc->confirmed_at)<dt>Confirmat</dt><dd>{{ $doc->confirmed_at->format('d.m.Y H:i') }}</dd>@endif
    @if ($doc->reverses_id)<dt>Stornează</dt><dd><a href="{{ route('admin.documents.show', $doc->reverses_id) }}">documentul #{{ $doc->reverses_id }}</a></dd>@endif
    @if ($doc->reversal)<dt>Stornat prin</dt><dd><a href="{{ route('admin.documents.show', $doc->reversal) }}">{{ $doc->reversal->number }}</a> — {{ $doc->reversal->reason }}</dd>@endif
  </dl>
</div>
@if ($doc->lines->isNotEmpty())
<div class="table-wrap"><table>
<thead><tr><th>Articol</th><th>Lot</th><th class="num">Cantitate</th><th>UM</th><th class="num">Cantitate bază</th><th class="num">Cost unitar</th></tr></thead>
<tbody>@foreach ($doc->lines as $l)<tr><td>{{ $l->item->name }}</td><td>{{ $l->lot?->code ?? $l->lot_code }}</td><td class="num">{{ $l->quantity }}</td><td>{{ $l->unit->code }}</td><td class="num">{{ $l->base_quantity }}</td><td class="num">{{ $l->unit_cost ?? $l->lot?->unit_cost }}</td></tr>@endforeach</tbody>
</table></div>
@endif
@if ($doc->movements->isNotEmpty())
<h2>Mișcări în registru</h2>
<div class="table-wrap"><table>
<thead><tr><th>Moment</th><th>Fel</th><th>Articol</th><th>Lot</th><th class="num">Cantitate</th><th class="num">Valoare (lei)</th></tr></thead>
<tbody>@foreach ($doc->movements as $m)<tr><td>{{ $m->moved_at->format('d.m.Y H:i') }}</td><td>{{ $m->kind }}</td><td>{{ $m->lot->item->name }}</td><td>{{ $m->lot->code }}</td><td class="num">{{ $m->quantity }}</td><td class="num">{{ $m->value }}</td></tr>@endforeach</tbody>
</table></div>
@endif
<div class="form-actions no-print">
  @if ($doc->status === 'ciorna')
    @if (auth()->user()->allows('stoc.confirma', $doc->warehouse->location_id, true))
      <form method="post" action="{{ route('admin.documents.confirm', $doc) }}" data-confirm="Confirmați documentul? Mișcările validate nu mai pot fi modificate, doar stornate.">@csrf<button class="btn primary">Confirmă</button></form>
    @endif
    @if (auth()->user()->allows('stoc.editeaza', $doc->warehouse->location_id, true))
      <form method="post" action="{{ route('admin.documents.destroy', $doc) }}" data-confirm="Ștergeți ciorna?">@csrf @method('delete')<button class="btn danger">Șterge ciorna</button></form>
    @endif
  @elseif ($doc->status === 'confirmat')
    @if ($doc->type === 'transfer' && $doc->transfer_state === 'expediat' && auth()->user()->allows('stoc.confirma', $doc->destWarehouse->location_id, true))
      <form method="post" action="{{ route('admin.documents.receive', $doc) }}">@csrf<button class="btn primary">Recepționează în {{ $doc->destWarehouse->code }}</button></form>
    @endif
    @if (!in_array($doc->type, ['productie', 'vanzare', 'storno']) && auth()->user()->allows('stoc.storneaza', $doc->warehouse->location_id, true))
      <form method="post" action="{{ route('admin.documents.reverse', $doc) }}" class="filters" data-confirm="Stornați documentul?">@csrf
        <label>Motivul stornării <input name="reason" required minlength="3" maxlength="255"></label><button class="btn danger">Stornează</button></form>
    @endif
  @endif
</div>
@endsection
