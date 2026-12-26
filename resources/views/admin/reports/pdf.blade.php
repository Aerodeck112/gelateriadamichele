<!doctype html><html lang="ro"><head><meta charset="utf-8"><style>
body{font-family:"DejaVu Sans",sans-serif;font-size:9pt;color:#222}h1{font-size:13pt;margin:0 0 4px}p{margin:0 0 8px;color:#555}
table{border-collapse:collapse;width:100%}th,td{border:1px solid #999;padding:3px 5px;text-align:left}th{background:#eee}
</style></head><body>
<h1>{{ config('app.name') }} — {{ $title }}</h1>
<p>Perioada: {{ $from ?: '—' }} – {{ $to ?: '—' }} · Generat: {{ now()->format('d.m.Y H:i') }}</p>
@if ($data['note'])<p>{{ $data['note'] }}</p>@endif
<table><thead><tr>@foreach ($data['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
<tbody>@forelse ($data['rows'] as $r)<tr>@foreach ($r as $v)<td>{{ $v ?? '—' }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($data['columns']) }}">Fără date.</td></tr>@endforelse</tbody></table>
</body></html>
