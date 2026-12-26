@extends('admin.layout')
@section('title', 'Panou')
@section('content')
<form class="filters" method="get">
  <label>De la <input type="date" name="from" value="{{ $from }}"></label><label>Până la <input type="date" name="to" value="{{ $to }}"></label>
  <label>Locație <select name="location"><option value="">Toate</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($loc?->id === $l->id)>{{ $l->name }}</option>@endforeach</select></label>
  <button class="btn">Aplică</button>
</form>
@php $n = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
@if (!$d)<p class="empty">Rolul dumneavoastră nu are încă module vizibile pe panou. Folosiți meniul pentru secțiunile la care aveți acces.</p>@endif

@php
$alerts = [];
if (($d['expirate'] ?? 0) > 0) $alerts[] = ['bad', $d['expirate'].' loturi expirate încă în stoc', route('admin.stock.index')];
if (($d['expira'] ?? 0) > 0) $alerts[] = ['alert', $d['expira'].' loturi expiră în 7 zile', route('admin.stock.index')];
if (($d['sub_prag'] ?? 0) > 0) $alerts[] = ['alert', $d['sub_prag'].' articole sub pragul minim', route('admin.stock.index')];
if (($d['tranzit'] ?? 0) > 0) $alerts[] = ['alert', $d['tranzit'].' transferuri expediate, nerecepționate', route('admin.documents.index', ['type' => 'transfer'])];
if (($d['cereri_termen'] ?? 0) > 0) $alerts[] = ['bad', $d['cereri_termen'].' cereri cu termen depășit', route('admin.inquiries.index')];
if (($d['notificari_esuate'] ?? 0) > 0) $alerts[] = ['alert', $d['notificari_esuate'].' notificări e-mail eșuate (cererile sunt salvate)', route('admin.inquiries.index')];
if (isset($d['incasari']) && (float) $d['incasari']->dif != 0.0) $alerts[] = ['alert', 'Diferențe între total Z și plăți: '.$n($d['incasari']->dif).' lei', route('admin.z.index')];
if (($d['locatii_neverificate'] ?? 0) > 0) $alerts[] = ['alert', $d['locatii_neverificate'].' locații cu activitate sau program neconfirmat', route('admin.crud.index', 'locatii')];
if (isset($d['fara_disponibilitate']) && $d['fara_disponibilitate']->isNotEmpty()) $alerts[] = ['alert', '„Ce găsești azi” nepublicat pentru: '.$d['fara_disponibilitate']->implode(', '), route('admin.availability.index')];
@endphp
@if ($d)
<h2>Atenționări</h2>
@if (!$alerts)<p class="empty">Nicio atenționare în acest moment.</p>@else
<div class="cards">@foreach ($alerts as [$cls, $text, $url])<a class="card {{ $cls }}" href="{{ $url }}" style="text-decoration:none;color:inherit">{{ $text }} →</a>@endforeach</div>@endif
<h2>Perioada {{ \Illuminate\Support\Carbon::parse($from)->format('d.m.Y') }} – {{ \Illuminate\Support\Carbon::parse($to)->format('d.m.Y') }}{{ $loc ? ' · '.$loc->name : '' }}</h2>
<div class="cards">
  @isset($d['incasari'])<div class="card"><h3>Încasări (rapoarte Z)</h3><p class="big">{{ $n($d['incasari']->total) }} lei</p><p class="hint">{{ $d['incasari']->n }} rapoarte Z{{ $d['incasari']->n ? '' : ' — nimic înregistrat în perioadă' }}</p></div>@endisset
  @isset($d['productie'])<div class="card"><h3>Producție</h3><p class="big">{{ $d['productie']->n }} fișe</p><p class="hint">cost materiale {{ $n($d['productie']->cost) }} lei</p></div>@endisset
  @isset($d['stoc_valoare'])<div class="card"><h3>Valoare stoc (acum)</h3><p class="big">{{ $n($d['stoc_valoare']) }} lei</p><p class="hint">{{ $d['ciorne'] }} documente în ciornă</p></div>@endisset
  @isset($d['cereri_noi'])<div class="card"><h3>Cereri</h3><p class="big">{{ $d['cereri_noi'] }} noi</p><p class="hint">{{ $d['cereri_perioada'] }} primite în perioadă</p></div>@endisset
</div>
@endif
@endsection
