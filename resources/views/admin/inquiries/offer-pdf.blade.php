<!doctype html><html lang="ro"><head><meta charset="utf-8"><style>
body{font-family:"DejaVu Sans",sans-serif;font-size:10.5pt;color:#2b1d14}h1{font-size:18pt;margin:0}h2{font-size:12pt}
table{border-collapse:collapse;width:100%;margin-top:12px}th,td{border-bottom:1px solid #bbb;padding:6px 4px;text-align:left}.num{text-align:right}.muted{color:#666}
</style></head><body>
<h1>{{ config('app.name') }}</h1>
<p class="muted">{{ \App\Domain\Content\Models\Setting::find('organizatie')?->value['legal_name'] ?? '' }}</p>
<h2>Ofertă {{ $offer->number }}</h2>
<p>Data: {{ $offer->created_at->format('d.m.Y') }}{{ $offer->valid_until ? ' · Valabilă până la '.$offer->valid_until->format('d.m.Y') : '' }}<br>
Cerere: {{ $offer->inquiry->reference }} · Către: {{ $offer->inquiry->name }}
@if ($offer->inquiry->event_date)
<br>Eveniment: {{ $offer->inquiry->event_type }}, {{ $offer->inquiry->event_date->format('d.m.Y') }}, {{ $offer->inquiry->event_city }}, aprox. {{ $offer->inquiry->guests }} invitați
@endif
</p>
<table><thead><tr><th>Descriere</th><th class="num">Cantitate</th><th class="num">Preț unitar (lei)</th><th class="num">Valoare (lei)</th></tr></thead><tbody>
@foreach ($offer->lines as $l)<tr><td>{{ $l['descriere'] }}</td><td class="num">{{ $l['cantitate'] }}</td><td class="num">{{ number_format((float) $l['pret_unitar'], 2, ',', '.') }}</td><td class="num">{{ number_format((float) $l['cantitate'] * (float) $l['pret_unitar'], 2, ',', '.') }}</td></tr>
@endforeach
<tr><td colspan="3" class="num"><strong>Total</strong></td><td class="num"><strong>{{ number_format((float) $offer->total, 2, ',', '.') }}</strong></td></tr></tbody></table>
@if ($offer->notes)
<p>{{ $offer->notes }}</p>
@endif
</body></html>
