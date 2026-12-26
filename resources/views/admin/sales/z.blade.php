@extends('admin.layout')
@section('title', 'Rapoarte Z')
@section('content')
<p class="mode-banner">Aplicația nu emite documente fiscale. Rapoartele Z se introduc manual sau prin import CSV, după ce au fost emise de casa de marcat.
@foreach ($registers as $r)<br><strong>{{ $r->serial }}</strong> ({{ $r->location->name }}): lucrează <strong>{{ ['manual' => 'manual', 'import' => 'prin import', 'conectat' => 'conectat'][$r->mode] ?? $r->mode }}</strong>@endforeach</p>
@if ($registers->isEmpty())<p class="empty">Nicio casă de marcat la care aveți acces. Definiți casele în Nomenclatoare → Case de marcat.</p>@else
@if ($editable->isNotEmpty())
<form method="post" action="{{ route('admin.z.store') }}" class="filters">@csrf
  <label>Casă <select name="cash_register_id" required>@foreach ($editable as $r)<option value="{{ $r->id }}" @selected(old('cash_register_id') == $r->id)>{{ $r->serial }} · {{ $r->location->name }}</option>@endforeach</select></label>
  <label>Data fiscală <input type="date" name="fiscal_date" value="{{ old('fiscal_date', now()->toDateString()) }}" required></label>
  <label>Nr. Z <input name="z_number" inputmode="numeric" size="6" value="{{ old('z_number') }}" required></label>
  <label>Total <input name="total" inputmode="decimal" size="8" value="{{ old('total') }}" required></label>
  <label>Numerar <input name="cash" inputmode="decimal" size="8" value="{{ old('cash') }}"></label>
  <label>Card <input name="card" inputmode="decimal" size="8" value="{{ old('card') }}"></label>
  <label>Alte plăți <input name="other" inputmode="decimal" size="8" value="{{ old('other') }}"></label>
  <button class="btn primary">Înregistrează Z</button>
</form>@endif
<form class="filters" method="get">
  <label>Casă <select name="register"><option value="">Toate</option>@foreach ($registers as $r)<option value="{{ $r->id }}" @selected(request('register') == $r->id)>{{ $r->serial }}</option>@endforeach</select></label>
  <label>De la <input type="date" name="from" value="{{ request('from') }}"></label><label>Până la <input type="date" name="to" value="{{ request('to') }}"></label><button class="btn">Filtrează</button>
</form>
@if ($reports->isEmpty())<p class="empty">Niciun raport Z înregistrat.</p>@else
<div class="table-wrap"><table><thead><tr><th>Casă</th><th>Data fiscală</th><th class="num">Nr. Z</th><th class="num">Total</th><th class="num">Numerar</th><th class="num">Card</th><th class="num">Alte</th><th>Reconciliere plăți</th><th>Față de vânzările detaliate</th></tr></thead><tbody>
@foreach ($reports as $z)<tr><td>{{ $z->cashRegister->serial }}</td><td>{{ $z->fiscal_date->format('d.m.Y') }}</td><td class="num">{{ $z->z_number }}</td><td class="num">{{ $z->total }}</td><td class="num">{{ $z->cash }}</td><td class="num">{{ $z->card }}</td><td class="num">{{ $z->other }}</td>
<td>@if ($z->rec['diferenta_plati'] === '0.00')<span class="badge ok">Corect</span>@else<span class="badge bad">Diferență {{ $z->rec['diferenta_plati'] }}</span>@endif</td>
<td>@if ($z->rec['detaliat'] === null)<span class="badge">Fără import detaliat</span>@elseif ($z->rec['diferenta_detaliat'] === '0.00')<span class="badge ok">Corect</span>@else<span class="badge warn">Diferență {{ $z->rec['diferenta_detaliat'] }}</span>@endif</td></tr>@endforeach
</tbody></table></div>{{ $reports->links('admin.partials.pagination') }}@endif
@endif
@endsection
