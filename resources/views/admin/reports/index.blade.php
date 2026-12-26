@extends('admin.layout')
@section('title', $key ? $reports[$key] : 'Rapoarte')
@section('content')
<form class="filters" method="get">
  <label>Raport <select name="raport" required><option value="">Alegeți…</option>@foreach ($reports as $k => $l)<option value="{{ $k }}" @selected($key === $k)>{{ $l }}</option>@endforeach</select></label>
  <label>De la <input type="date" name="from" value="{{ request('from', now()->startOfMonth()->toDateString()) }}"></label>
  <label>Până la <input type="date" name="to" value="{{ request('to', now()->toDateString()) }}"></label>
  <label>Gestiune <select name="warehouse"><option value="">Toate</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse') == $w->id)>{{ $w->code }}</option>@endforeach</select></label>
  <button class="btn primary">Afișează</button>
  @if ($key && auth()->user()->allows('rapoarte.exporta'))
    <button class="btn" name="format" value="csv">Export CSV</button><button class="btn" name="format" value="pdf">Export PDF</button>
  @endif
</form>
@if ($data)
  @if ($data['note'])<p class="mode-banner">{{ $data['note'] }}</p>@endif
  @if (!$data['rows'])<p class="empty">Nu există date pentru perioada și filtrele alese.</p>@else
  <div class="table-wrap"><table><thead><tr>@foreach ($data['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
  <tbody>@foreach ($data['rows'] as $r)<tr>@foreach ($r as $v)<td @class(['num' => is_numeric($v)])>{{ $v ?? '—' }}</td>@endforeach</tr>@endforeach</tbody></table></div>
  @endif
@else
  <p class="empty">Alegeți un raport și perioada. Metoda de cost: identificare specifică pe lot; costurile includ doar materialele.</p>
@endif
@endsection
