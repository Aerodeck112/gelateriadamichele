@extends('admin.layout')
@section('title', 'Dispozitive')
@section('content')
<p class="mode-banner">Tabletele rulează doar aplicația casei și comandă aparatul fiscal Datecs prin Bluetooth. Bonul fiscal este emis de aparat; panoul doar consemnează ce raportează tableta.</p>
@if ($registers->isNotEmpty())
<form method="post" action="{{ route('admin.devices.code') }}" class="filters">@csrf
  <label>Casă de marcat <select name="cash_register_id" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->serial }} · {{ $r->location->name }}</option>@endforeach</select></label>
  <button class="btn primary">Generează cod de activare</button>
</form>
<p class="hint" style="margin:-6px 0 14px">Codul este valabil {{ \App\Domain\Sales\Services\DeviceService::CODE_MINUTES }} minute, poate fi folosit o singură dată și se afișează o singură dată. Un cod nou îl anulează pe cel nefolosit al aceleiași case.</p>
@endif
@if ($registers->isEmpty())<p class="flash err">Nu aveți acces la nicio casă de marcat. Adăugați mai întâi casa locației în <a href="{{ route('admin.crud.index', ['case']) }}">Nomenclatoare → Case de marcat</a>, apoi generați aici codul de activare al tabletei.</p>@endif
@if ($devices->isEmpty())<p class="empty">Niciun dispozitiv activat la casele la care aveți acces.</p>@else
<div class="table-wrap"><table><thead><tr><th>Dispozitiv</th><th>Casă</th><th>Locație</th><th>Văzut ultima dată</th><th>Versiune aplicație</th><th>Imprimantă fiscală</th><th>Stare</th><th><span class="sr-only">Acțiuni</span></th></tr></thead><tbody>
@foreach ($devices as $d)
@php $imp = $d->last_status['imprimanta'] ?? null; $bat = $d->last_status['baterie'] ?? null; @endphp
<tr><td data-label="Dispozitiv"><strong>{{ $d->name }}</strong>@if ($d->model)<br><span class="hint">{{ $d->model }}</span>@endif</td>
<td data-label="Casă">{{ $d->cashRegister->serial }}</td><td data-label="Locație">{{ $d->cashRegister->location->name }}</td>
<td data-label="Văzut ultima dată">@if ($d->last_seen_at){{ $d->last_seen_at->format('d.m.Y H:i') }}@if (!$d->revoked_at && $d->last_seen_at->lt(now()->subMinutes(15))) <span class="badge warn">fără semnal</span>@endif @else — @endif @if ($bat !== null)<br><span class="hint">baterie {{ $bat }}%</span>@endif</td>
<td data-label="Versiune aplicație">{{ $d->app_version ?? '—' }}</td>
<td data-label="Imprimantă fiscală">@if ($imp === null)<span class="badge">necunoscut</span>@elseif ($imp['conectata'])<span class="badge ok">conectată</span>@else<span class="badge bad">neconectată</span>@endif @if (!empty($imp['stare']))<br><span class="hint">{{ $imp['stare'] }}</span>@endif</td>
<td data-label="Stare">@if ($d->revoked_at)<span class="badge bad">revocat</span><br><span class="hint">{{ $d->revoked_at->format('d.m.Y H:i') }}</span>@else<span class="badge ok">activ</span>@endif</td>
<td class="row-actions">@if (!$d->revoked_at && in_array($d->cash_register_id, $manageable, true))
<form method="post" action="{{ route('admin.devices.revoke', $d) }}" data-confirm="Revocați dispozitivul „{{ $d->name }}”? Nu va mai putea trimite vânzări până la o nouă activare.">@csrf<button class="btn link danger">Revocă</button></form>@endif</td></tr>
@endforeach
</tbody></table></div>@endif

@if ($reviewCount)
<h2>Bonuri de verificat ({{ $reviewCount }})</h2>
<p class="hint">Bonuri deja emise de aparatul fiscal, primite de la tabletă, la care ceva nu s-a legat (PLU fără produs asociat, stoc insuficient, totaluri diferite). Vânzarea este păstrată; după ce corectați maparea PLU sau stocul, apăsați „Reia”.</p>
<div class="table-wrap"><table><thead><tr><th>Casă</th><th>Bon</th><th>Emis la</th><th class="num">Total</th><th>De ce</th><th><span class="sr-only">Acțiuni</span></th></tr></thead><tbody>
@foreach ($review as $s)<tr><td>{{ $s->cashRegister->serial }}</td><td>{{ $s->receipt_no }}</td><td>{{ $s->issued_at->format('d.m.Y H:i') }}</td><td class="num">{{ $s->total }}</td>
<td>@foreach ($s->warnings ?? [] as $w)<p style="margin:0">{{ $w['mesaj'] }}</p>@endforeach</td>
<td class="row-actions">@if (in_array($s->cash_register_id, $manageable, true))<form method="post" action="{{ route('admin.devices.reprocess', $s) }}">@csrf<button class="btn link">Reia</button></form>@endif</td></tr>@endforeach
</tbody></table></div>
@endif

@if ($canApk)
<h2>Aplicația pentru tablete (APK)</h2>
<div class="section">
@if ($apk)
<p>Versiune <strong>{{ $apk['versiune'] ?? 'nedeclarată' }}</strong> · {{ number_format($apk['marime'] / 1048576, 1, ',', '.') }} MB @if ($apk['incarcat_la'])· încărcată la {{ \Illuminate\Support\Carbon::parse($apk['incarcat_la'])->timezone(config('app.timezone'))->format('d.m.Y H:i') }}@endif</p>
<p class="hint">SHA-256: <code style="word-break:break-all">{{ $apk['sha256'] }}</code><br>Adresă de descărcare: <code>{{ \App\Domain\Sales\Services\AppPackage::url() }}</code></p>
@else
<p class="flash err">Nu este încărcat niciun pachet. Fără el, codul QR de provizionare nu poate fi generat; rămâne doar activarea cu cod tastat într-o aplicație instalată manual.</p>
@endif
<form method="post" action="{{ route('admin.devices.apk') }}" enctype="multipart/form-data" class="filters">@csrf
  <label>Pachet APK semnat <input type="file" name="apk" accept=".apk,application/vnd.android.package-archive" required></label>
  <label>Versiune <input name="versiune" size="10" placeholder="1.0.0" value="{{ old('versiune') }}" required></label>
  <button class="btn" data-confirm="Înlocuiți pachetul aplicației pentru toate tabletele care se vor provizioniza de acum înainte?">Încarcă APK</button>
</form>
<p class="hint">Se încarcă doar pachetul semnat cu cheia de producție. Fișierul se păstrează pe server în afara codului sursă și nu intră în arhivele de instalare. Limită: {{ \App\Domain\Sales\Services\AppPackage::MAX_BYTES / 1048576 }} MB (și limita de încărcare a serverului).</p>
</div>
@endif
@endsection
