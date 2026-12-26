@extends('admin.layout')
@section('title', 'Documente de stoc')
@section('actions')
@if (auth()->user()->allows('stoc.editeaza'))
  @foreach (\App\Http\Controllers\Admin\DocumentController::TYPES as $k => [$label])<a class="btn" href="{{ route('admin.documents.create', ['type' => $k]) }}">+ {{ $label }}</a>@endforeach
@endif
@endsection
@section('content')
<form class="filters" method="get">
  <label>Tip <select name="type"><option value="">Toate</option>@foreach (\App\Http\Controllers\Admin\DocumentController::ALL_TYPES as $k => [$label])<option value="{{ $k }}" @selected(request('type') === $k)>{{ $label }}</option>@endforeach</select></label>
  <label>Stare <select name="status"><option value="">Toate</option>@foreach (['ciorna' => 'Ciornă', 'confirmat' => 'Confirmat', 'stornat' => 'Stornat'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></label>
  <label>Gestiune <select name="warehouse"><option value="">Toate</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse') == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></label>
  <label>De la <input type="date" name="from" value="{{ request('from') }}"></label>
  <label>Până la <input type="date" name="to" value="{{ request('to') }}"></label>
  <button class="btn">Filtrează</button>
</form>
@if ($docs->isEmpty())
<p class="empty">Niciun document pentru filtrele alese. Începeți cu o recepție pentru a încărca stocul.</p>
@else
<div class="table-wrap"><table>
<thead><tr><th>Număr</th><th>Tip</th><th>Data</th><th>Gestiune</th><th>Stare</th></tr></thead>
<tbody>
@foreach ($docs as $d)
<tr>
  <td><a href="{{ route('admin.documents.show', $d) }}">{{ $d->number }}</a></td>
  <td>{{ \App\Http\Controllers\Admin\DocumentController::ALL_TYPES[$d->type][0] ?? $d->type }}</td>
  <td>{{ $d->doc_date->format('d.m.Y') }}</td>
  <td>{{ $d->warehouse->code }}@if ($d->destWarehouse) → {{ $d->destWarehouse->code }}@endif</td>
  <td>@include('admin.documents.status', ['doc' => $d])</td>
</tr>
@endforeach
</tbody></table></div>
{{ $docs->links('admin.partials.pagination') }}
@endif
@endsection
