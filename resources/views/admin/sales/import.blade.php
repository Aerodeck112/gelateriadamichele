@extends('admin.layout')
@section('title', 'Import vânzări și rapoarte Z')
@section('content')
<p class="mode-banner">Importul detaliat scade stocul pe produs, o singură dată. Reimportul aceluiași fișier nu produce dubluri. Încasările se raportează din rapoartele Z, nu din liniile detaliate.</p>
@if ($registers->isEmpty())<p class="empty">Nicio casă de marcat la care puteți importa.</p>@else
<form method="post" action="{{ route('admin.sales.step') }}" enctype="multipart/form-data" class="form">@csrf
  <div class="field"><label>Ce importați</label><select name="kind"><option value="vanzari">Vânzări detaliate (pe PLU)</option><option value="z">Rapoarte Z</option></select></div>
  <div class="field"><label>Casă</label><select name="cash_register_id" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->serial }} · {{ $r->location->name }}</option>@endforeach</select></div>
  <div class="field"><label>Fișier CSV (max. 5 MB)</label><input type="file" name="file" accept=".csv,.txt" required></div>
  <div class="field"><label>Separator</label><select name="delimiter"><option value=";">punct și virgulă ( ; )</option><option value="comma">virgulă ( , )</option><option value="tab">tab</option></select></div>
  <button class="btn primary">Continuă la maparea coloanelor</button>
</form>@endif
<h2>Importuri recente</h2>
@if ($imports->isEmpty())<p class="empty">Niciun import.</p>@else
<div class="table-wrap"><table><thead><tr><th>Moment</th><th>Casă</th><th>Fișier</th><th class="num">Linii</th><th class="num">Noi</th><th class="num">Dubluri sărite</th><th>Descărcare stoc</th></tr></thead><tbody>
@foreach ($imports as $i)<tr><td>{{ $i->created_at->format('d.m.Y H:i') }}</td><td>{{ $i->cashRegister->serial }}</td><td>{{ $i->filename }}</td><td class="num">{{ $i->lines_total }}</td><td class="num">{{ $i->lines_new }}</td><td class="num">{{ $i->lines_duplicate }}</td>
<td>@if ($i->stock_document_id)<a href="{{ route('admin.documents.show', $i->stock_document_id) }}">document</a>@else — @endif</td></tr>@endforeach</tbody></table></div>@endif
@endsection
