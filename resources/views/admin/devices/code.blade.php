@extends('admin.layout')
@section('title', 'Cod de activare')
@section('actions')<a class="btn" href="{{ route('admin.devices.index') }}">Înapoi la dispozitive</a>@endsection
@section('content')
<p class="flash err" role="alert">Această pagină se afișează o singură dată. După ce o închideți sau o reîncărcați, codul nu mai poate fi văzut; generați altul.</p>
<div class="section">
<p>Casa <strong>{{ $register->serial }}</strong> · {{ $register->location->name }}</p>
<p style="font-size:2.6rem;font-weight:700;letter-spacing:.12em;font-variant-numeric:tabular-nums;margin:.2em 0" aria-label="Cod de activare">{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</p>
<p>Valabil până la <strong>{{ $expires->timezone(config('app.timezone'))->format('H:i') }}</strong> ({{ $expires->timezone(config('app.timezone'))->format('d.m.Y') }}), o singură folosire.</p>
</div>

<h2>Varianta A — tabletă nouă sau resetată: scanați codul QR</h2>
@if ($qr)
<div class="section" style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start">
<div style="background:#fff;padding:8px;border:1px solid var(--line);border-radius:var(--radius);line-height:0">{!! $qr !!}</div>
<ol style="flex:1;min-width:260px;margin:0;padding-left:1.2em">
  <li>Readuceți tableta la setările din fabrică (Setări → Despre tabletă → Resetare din fabrică). O tabletă nouă, nepornită încă, este deja pregătită.</li>
  <li>La primul ecran („Bun venit” / alegerea limbii) atingeți de <strong>6 ori</strong> la rând același loc gol de pe ecran, până pornește cititorul de coduri QR. Nu adăugați niciun cont înainte.</li>
  <li>Dacă tableta cere, conectați-o la Wi-Fi ca să-și descarce cititorul QR, apoi scanați codul din stânga.</li>
  <li>Conectați tableta la Wi-Fi-ul locației când vi se cere. Tableta descarcă aplicația de pe site și o instalează singură.</li>
  <li>Acceptați mesajele despre „dispozitiv administrat de organizație”. Aplicația pornește singură, se asociază cu această casă și rămâne singura aplicație de pe tabletă.</li>
  <li>În aplicație, împerecheați aparatul fiscal Datecs DP-25 prin Bluetooth și verificați în această listă că dispozitivul apare „activ”, cu imprimanta „conectată”.</li>
</ol>
</div>
<p class="hint">Codul QR conține adresa aplicației, suma ei de control și codul de activare de mai sus. Nu îl fotografiați și nu îl trimiteți mai departe.</p>
@else
<p class="flash err">Codul QR de provizionare nu poate fi generat: nu este încărcat pachetul aplicației (APK). Un administrator îl încarcă din pagina Dispozitive → „Aplicația pentru tablete”. Până atunci se poate folosi doar varianta B.</p>
@endif

<h2>Varianta B — aplicația este deja instalată: tastați codul</h2>
<div class="section"><ol style="margin:0;padding-left:1.2em">
  <li>Deschideți aplicația pe tabletă. La ecranul „Activare” introduceți adresa serverului: <code>{{ $server }}</code></li>
  <li>Tastați cele 8 cifre ale codului de mai sus și apăsați „Activează”.</li>
</ol></div>
@endsection
