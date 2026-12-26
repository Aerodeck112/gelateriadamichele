@extends('admin.layout')
@section('title', 'Import conținut')
@section('content')
<p class="mode-banner">Importul aduce paginile și fișierele din pachetul produs de <code>tools/capture</code>. Nu șterge nimic din ce există, nu suprascrie paginile editate în panou și creează doar ciorne: publicarea rămâne o decizie separată.</p>

<div class="section"><h2>1. Alegeți pachetul</h2>
@if (! $packages)
  <p class="empty">Nu există niciun pachet pe server.</p>
@else
<div class="table-wrap"><table>
  <thead><tr><th>Pachet</th><th>Modificat</th><th>Stare</th><th><span class="sr-only">Acțiuni</span></th></tr></thead>
  <tbody>@foreach ($packages as $p)
    <tr @if ($selected && $selected['name'] === $p['name']) class="is-current" aria-current="true" @endif>
      <td data-label="Pachet"><code>{{ $p['name'] }}</code></td><td data-label="Modificat">{{ date('d.m.Y H:i', $p['modified']) }}</td>
      <td data-label="Stare">@if (! $p['valid'])<span class="badge bad">incomplet</span>
        @elseif (! $p['state'])<span class="badge">neimportat</span>
        @elseif (! empty($p['state']['done']))<span class="badge ok">importat</span>
        @else<span class="badge warn">import întrerupt</span>@endif</td>
      <td class="row-actions"><a href="{{ route('admin.import.index', ['pachet' => $p['name']]) }}">Alege</a></td></tr>
  @endforeach</tbody>
</table></div>
@endif
<form method="post" action="{{ route('admin.import.upload') }}" enctype="multipart/form-data" class="filters" style="margin-top:14px">@csrf
  <label for="archive">Încarcă un pachet (arhivă ZIP) <input id="archive" type="file" name="archive" accept=".zip,application/zip" required></label>
  <button class="btn">Încarcă</button>
</form>
@error('archive')<p class="error">{{ $message }}</p>@enderror
<p class="hint">Arhiva conține <code>content.json</code>, <code>checksums.json</code> și dosarul <code>media/</code>. Pachetele mari se copiază prin FTP / managerul de fișiere într-un dosar nou din <code>{{ $baseDir }}</code> (limita de încărcare a serverului: {{ ini_get('upload_max_filesize') }}).</p>
</div>

@if ($selected)
<div class="section"><h2>2. Pachetul <code>{{ $selected['name'] }}</code></h2>
  @if ($problem)
    <p class="flash err">{{ $problem }}</p>
  @else
    <dl class="meta">
      <dt>Pagini</dt><dd>{{ $summary['pages'] }}</dd><dt>Fișiere media</dt><dd>{{ $summary['media'] }}</dd>
      @if ($summary['source'])<dt>Sursă</dt><dd>{{ $summary['source'] }}@if ($summary['platform']) ({{ $summary['platform'] }})@endif</dd>@endif
      @if ($summary['generated'])<dt>Generat</dt><dd>{{ $summary['generated'] }}</dd>@endif
      <dt>Integritate</dt><dd>@if ($summary['integrity_errors'])<span class="badge bad">{{ count($summary['integrity_errors']) }} fișiere lipsă sau modificate</span>@else<span class="badge ok">toate sumele de control corespund</span>@endif</dd>
    </dl>
    @if ($summary['integrity_errors'])
      <p class="error">Importul este blocat până când pachetul este complet. Fișiere cu probleme:</p>
      <ul>@foreach (array_slice($summary['integrity_errors'], 0, 50) as $f)<li><code>{{ $f }}</code></li>@endforeach</ul>
    @endif
    @if ($summary['orphans'])
      <p class="hint">Imagini folosite în pagini, dar absente din pachet ({{ count($summary['orphans']) }}) — secțiunile respective vor rămâne fără imagine:</p>
      <ul>@foreach (array_slice($summary['orphans'], 0, 30) as $o)<li><code>{{ $o }}</code></li>@endforeach</ul>
    @endif
    <form method="post" action="{{ route('admin.import.simulate', $selected['name']) }}">@csrf<button class="btn primary">Simulare</button></form>
    <p class="hint">Simularea verifică pachetul și arată ce s-ar întâmpla, fără să scrie nimic în baza de date sau în biblioteca media.</p>
  @endif
</div>

@if ($simulation && $simulation['package'] === $selected['name'])
@php $r = $simulation['report']; @endphp
<div class="section" id="simulare"><h2>Rezultatul simulării</h2>
  @if (! $r)
    <p class="flash err">Simularea s-a oprit la verificarea de integritate: {{ count($simulation['summary']['integrity_errors']) }} fișiere lipsă sau modificate.</p>
  @else
  <div class="cards">
    <div class="card"><h3>Pagini noi</h3><p class="big">{{ $r['pagini']['create'] }}</p></div>
    <div class="card"><h3>Pagini actualizate</h3><p class="big">{{ $r['pagini']['actualizate'] }}</p></div>
    <div class="card"><h3>Pagini neschimbate</h3><p class="big">{{ $r['pagini']['neschimbate'] }}</p></div>
    <div class="card @if ($r['pagini']['protejate_editare_locala']) alert @endif"><h3>Sărite (editate local)</h3><p class="big">{{ count($r['pagini']['protejate_editare_locala']) }}</p></div>
    <div class="card"><h3>Fișiere noi</h3><p class="big">{{ $r['media']['importat'] }}</p></div>
    <div class="card"><h3>Fișiere deja existente</h3><p class="big">{{ $r['media']['existent'] }}</p></div>
    <div class="card @if ($simulation['summary']['orphans']) alert @endif"><h3>Imagini lipsă din pachet</h3><p class="big">{{ count($simulation['summary']['orphans']) }}</p></div>
  </div>
  @if ($r['pagini']['protejate_editare_locala'])<p>Pagini care nu vor fi atinse, fiindcă au fost editate în panou: @foreach ($r['pagini']['protejate_editare_locala'] as $path)<code>{{ $path }}</code>@if (! $loop->last), @endif @endforeach</p>@endif
  <p class="hint">Nimic nu a fost scris. Paginile noi și actualizate vor apărea ca ciorne.</p>
  @endif
</div>
@endif

@if (! $problem && ! $summary['integrity_errors'])
@php $st = $selected['state']; $done = ! empty($st['done']); $total = $summary['pages'] + $summary['media']; $at = $st ? $st['media_done'] + $st['pages_done'] : 0; @endphp
<div class="section" id="import"><h2>3. Import</h2>
  @if ($st)
    <p><progress max="{{ max($total, 1) }}" value="{{ $at }}" data-import-progress aria-label="Progresul importului"></progress>
      <span data-import-text>{{ $st['media_done'] }} din {{ $summary['media'] }} fișiere, {{ $st['pages_done'] }} din {{ $summary['pages'] }} pagini</span></p>
  @endif
  @unless ($done)
    <form method="post" action="{{ route('admin.import.run', $selected['name']) }}" data-import-run @unless ($st) data-confirm="Porniți importul real? Se creează fișiere media și ciorne de pagini." @endunless>@csrf
      <button class="btn primary">{{ $st ? 'Continuă importul' : 'Pornește importul' }}</button></form>
    <p class="hint">Importul rulează în loturi mici și poate fi întrerupt și reluat oricând; ce s-a importat deja nu se repetă.</p>
    <p class="flash err" data-import-error hidden></p>
  @else
    @php $rep = $st['report']; @endphp
    <h3>Raport de reconciliere</h3>
    <div class="cards">
      <div class="card"><h3>Pagini create</h3><p class="big">{{ $rep['pagini']['create'] }}</p></div>
      <div class="card"><h3>Pagini actualizate</h3><p class="big">{{ $rep['pagini']['actualizate'] }}</p></div>
      <div class="card"><h3>Pagini neschimbate</h3><p class="big">{{ $rep['pagini']['neschimbate'] }}</p></div>
      <div class="card @if ($rep['pagini']['protejate_editare_locala']) alert @endif"><h3>Sărite (editate local)</h3><p class="big">{{ count($rep['pagini']['protejate_editare_locala']) }}</p></div>
      <div class="card"><h3>Fișiere importate</h3><p class="big">{{ $rep['media']['importat'] }}</p></div>
      <div class="card"><h3>Fișiere deja existente</h3><p class="big">{{ $rep['media']['existent'] }}</p></div>
      <div class="card @if ($rep['media']['refuzat']) bad @endif"><h3>Fișiere refuzate</h3><p class="big">{{ count($rep['media']['refuzat']) }}</p></div>
      <div class="card"><h3>Redirecționări create</h3><p class="big">{{ $rep['redirectionari'] }}</p></div>
    </div>
    @if ($rep['media']['refuzat'])<p>Fișiere refuzate:</p><ul>@foreach ($rep['media']['refuzat'] as $f)<li>{{ $f }}</li>@endforeach</ul>@endif
    @if ($reconciliation)
      <p>În biblioteca media se află acum <strong>{{ $reconciliation['media_present'] }} din {{ $reconciliation['media_total'] }}</strong> fișiere ale pachetului @if ($reconciliation['media_missing']); lipsesc {{ count($reconciliation['media_missing']) }}@endif.</p>
      <div class="table-wrap"><table><thead><tr><th>Cale</th><th>Stare acum</th><th>Observații</th><th></th></tr></thead><tbody>
      @foreach ($reconciliation['pages'] as $row)
        <tr><td><code>{{ $row['path'] }}</code></td>
          <td><span class="badge {{ ['lipsește' => 'bad', 'publicată' => 'ok', 'ciornă' => 'warn'][$row['state']] }}">{{ $row['state'] }}</span></td>
          <td>@if ($row['local'])editată local — neatinsă de import @endif</td>
          <td class="row-actions">@if ($row['page'])<a href="{{ route('admin.pages.edit', $row['page']) }}">Deschide</a>@endif</td></tr>
      @endforeach
      </tbody></table></div>
      <p class="hint">Paginile „ciornă” trebuie verificate și publicate din ecranul Pagini.</p>
    @endif
  @endunless
  @if ($st)
    <form method="post" action="{{ route('admin.import.reset', $selected['name']) }}" data-confirm="Resetați starea importului? Conținutul deja importat rămâne; pachetul va fi parcurs din nou de la început." style="margin-top:12px">@csrf<button class="btn link">Resetează starea importului</button></form>
  @endif
</div>
@endif
@endif
@endsection
