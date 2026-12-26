@extends('admin.layout')
@section('title', 'Pagină: '.$page->title)
@section('actions')
<a class="btn" href="{{ route('admin.pages.index') }}">Toate paginile</a>
@if ($page->published_version_id)<a class="btn" href="{{ url($page->path) }}" target="_blank" rel="noopener">Vezi pe site</a>@endif
@if ($current)<a class="btn" href="{{ route('admin.pages.preview', [$page, $current]) }}" target="_blank" rel="noopener">Previzualizează versiunea {{ $current->version }}</a>@endif
@endsection
@section('content')
@php
  $types = \App\Http\Controllers\Admin\PageController::TYPES;
  $statuses = ['ciorna' => ['Ciornă', ''], 'programat' => ['Programată', 'info'], 'publicat' => ['Publică', 'ok'], 'arhivat' => ['Arhivată', '']];
  $latest = $versions->first(); $tz = 'Europe/Bucharest';
  $dis = $canEdit ? '' : 'disabled';
@endphp
<p class="mode-banner">
  Cale: <code>{{ $page->path }}</code> ·
  @if ($page->published)pe site este publică <strong>versiunea {{ $page->published->version }}</strong>@else pagina <strong>nu este publică</strong>@endif.
  @if ($current && $latest && $current->id !== $latest->id) Aveți deschisă versiunea {{ $current->version }} (nu cea mai nouă); salvarea creează o versiune nouă, fără să modifice istoricul.@endif
  @if ($page->locally_edited) Pagina este marcată „editată local”: importul de conținut nu o suprascrie.@endif
</p>
@if ($unsaved)<p class="flash err" role="status">Modificările de mai jos nu sunt încă salvate. Apăsați „Salvează ciorna”.</p>@endif

<form method="post" action="{{ route('admin.pages.save', $page) }}" class="form wide" id="sectiuni">@csrf
  <input type="hidden" name="sections_present" value="1">
  {{-- Enter într-un câmp de text trebuie să salveze, nu să mute o secțiune. --}}
  @if ($canEdit)<button class="sr-only" name="op" value="save" tabindex="-1" aria-hidden="true">Salvează ciorna</button>@endif
  <div class="field"><label for="title">Titlul paginii <span aria-hidden="true">*</span></label><input id="title" name="title" value="{{ old('title', $content['title'] ?? $page->title) }}" required maxlength="255" {{ $dis }}></div>
  <div class="field"><label for="seo_title">Titlu SEO</label><input id="seo_title" name="seo_title" value="{{ old('seo_title', $content['seo_title'] ?? '') }}" maxlength="255" {{ $dis }}>
    <p class="hint">Apare în fila browserului și în rezultatele căutării. Dacă rămâne gol, se folosește titlul paginii.</p></div>
  <div class="field"><label for="seo_description">Descriere SEO</label><textarea id="seo_description" name="seo_description" rows="2" maxlength="500" {{ $dis }}>{{ old('seo_description', $content['seo_description'] ?? '') }}</textarea>
    <p class="hint">Una–două propoziții (recomandat sub 160 de caractere).</p></div>

  <h2>Secțiuni</h2>
  @if (! $sections)<p class="empty">Pagina nu are încă secțiuni. Adăugați una cu butoanele de mai jos.</p>@endif
  @foreach ($sections as $i => $s)
    @php $t = $s['type']; $n = "sections[$i]"; $fid = "s{$i}_"; $last = $i === count($sections) - 1; @endphp
    <fieldset class="block @error('s'.$i) has-error @enderror" id="sec{{ $i }}">
      <legend>{{ $i + 1 }}. {{ $types[$t] }}</legend>
      <input type="hidden" name="{{ $n }}[type]" value="{{ $t }}">
      @if (!empty($s['source']))<input type="hidden" name="{{ $n }}[source]" value="{{ $s['source'] }}">@endif
      @error('s'.$i)<p class="error">{{ $message }}</p>@enderror
      @switch($t)
        @case('heading')
          <div class="filters">
            <label for="{{ $fid }}level">Nivel <select id="{{ $fid }}level" name="{{ $n }}[level]" {{ $dis }}>@foreach ([2 => 'Titlu de secțiune (H2)', 3 => 'Subtitlu (H3)', 4 => 'Subtitlu mic (H4)'] as $lv => $ll)<option value="{{ $lv }}" @selected((int) ($s['level'] ?? 2) === $lv)>{{ $ll }}</option>@endforeach</select></label>
            <label for="{{ $fid }}text" style="flex:1">Text <input id="{{ $fid }}text" name="{{ $n }}[text]" value="{{ $s['text'] ?? '' }}" maxlength="300" style="width:100%" {{ $dis }}></label>
          </div>
          @break
        @case('text')
          <label for="{{ $fid }}text" class="sr-only">Text</label><textarea id="{{ $fid }}text" name="{{ $n }}[text]" rows="6" {{ $dis }}>{{ $s['text'] ?? '' }}</textarea>
          <p class="hint">Un rând liber separă paragrafele.</p>
          @break
        @case('list')
          <label for="{{ $fid }}items" class="sr-only">Elemente</label><textarea id="{{ $fid }}items" name="{{ $n }}[items]" rows="5" {{ $dis }}>{{ is_array($s['items'] ?? null) ? implode("\n", $s['items']) : ($s['items'] ?? '') }}</textarea>
          <p class="hint">Câte un element pe rând.</p>
          <label class="check"><input type="checkbox" name="{{ $n }}[ordered]" value="1" @checked(!empty($s['ordered'])) {{ $dis }}> Listă numerotată</label>
          @break
        @case('button')
          <div class="filters">
            <label for="{{ $fid }}text">Text buton <input id="{{ $fid }}text" name="{{ $n }}[text]" value="{{ $s['text'] ?? '' }}" maxlength="120" {{ $dis }}></label>
            <label for="{{ $fid }}href" style="flex:1">Legătură <input id="{{ $fid }}href" name="{{ $n }}[href]" value="{{ $s['href'] ?? '' }}" maxlength="700" placeholder="/contact sau https://…" style="width:100%" {{ $dis }}></label>
          </div>
          @break
        @case('image')
          @php $im = $media->first(fn ($m) => $m->id === (int) ($s['media_id'] ?? 0)) ?? (empty($s['media_id']) ? $media->firstWhere('sha256', $s['sha256'] ?? '-') : null); @endphp
          @if (!empty($s['sha256']))<input type="hidden" name="{{ $n }}[sha256]" value="{{ $s['sha256'] }}">@endif
          @if (!empty($s['sha256']) && empty($s['media_id']))<p class="hint">Imagine venită din import @if ($im): fișierul #{{ $im->id }}@else (fișierul lipsește din biblioteca media)@endif. Alegeți alt fișier doar dacă vreți să o înlocuiți.</p>@endif
          <div class="field"><label for="{{ $fid }}media">Imagine</label>
            @include('admin.partials.media-picker', ['name' => $n.'[media_id]', 'value' => $s['media_id'] ?? '', 'id' => $fid.'media', 'item' => $im, 'kind' => 'imagini', 'multi' => false])</div>
          <div class="filters">
            <label for="{{ $fid }}alt" style="flex:1">Text alternativ (dacă diferă de cel din bibliotecă) <input id="{{ $fid }}alt" name="{{ $n }}[alt]" value="{{ $s['alt'] ?? '' }}" maxlength="500" style="width:100%" {{ $dis }}></label>
            <label for="{{ $fid }}caption">Legendă <input id="{{ $fid }}caption" name="{{ $n }}[caption]" value="{{ $s['caption'] ?? '' }}" maxlength="500" {{ $dis }}></label>
            <label for="{{ $fid }}credit">Credit foto <input id="{{ $fid }}credit" name="{{ $n }}[credit]" value="{{ $s['credit'] ?? '' }}" maxlength="255" {{ $dis }}></label>
          </div>
          @break
        @case('video')
          <div class="field"><label for="{{ $fid }}media">Fișier video</label>
            @include('admin.partials.media-picker', ['name' => $n.'[media_id]', 'value' => $s['media_id'] ?? '', 'id' => $fid.'media', 'item' => $media->firstWhere('id', (int) ($s['media_id'] ?? 0)), 'kind' => 'video', 'multi' => false])</div>
          <div class="filters">
            <label for="{{ $fid }}poster" style="flex:1">Imagine de copertă (adresă) <input id="{{ $fid }}poster" name="{{ $n }}[poster]" value="{{ $s['poster'] ?? '' }}" maxlength="700" style="width:100%" {{ $dis }}></label>
            <label for="{{ $fid }}caption">Legendă <input id="{{ $fid }}caption" name="{{ $n }}[caption]" value="{{ $s['caption'] ?? '' }}" maxlength="500" {{ $dis }}></label>
          </div>
          @break
        @case('faq')
          @php $rows = array_values(array_filter((array) ($s['items'] ?? []), fn ($r) => is_array($r) && (trim((string) ($r['q'] ?? '')) !== '' || trim((string) ($r['a'] ?? '')) !== ''))); $rows[] = []; @endphp
          @foreach ($rows as $j => $r)
            <div class="subrow">
              <label for="{{ $fid }}q{{ $j }}">Întrebarea {{ $j + 1 }} <input id="{{ $fid }}q{{ $j }}" name="{{ $n }}[items][{{ $j }}][q]" value="{{ $r['q'] ?? '' }}" maxlength="500" {{ $dis }}></label>
              <label for="{{ $fid }}a{{ $j }}">Răspuns <textarea id="{{ $fid }}a{{ $j }}" name="{{ $n }}[items][{{ $j }}][a]" rows="2" {{ $dis }}>{{ $r['a'] ?? '' }}</textarea></label>
            </div>
          @endforeach
          <p class="hint">Rândurile goale sunt ignorate. Pentru a scoate o întrebare, goliți ambele câmpuri.</p>
          @if ($canEdit)<button class="btn" name="op" value="row:{{ $i }}" formnovalidate>+ Rând nou</button>@endif
          @break
        @case('steps')
          @php $rows = array_values(array_filter((array) ($s['items'] ?? []), fn ($r) => is_array($r) && (trim((string) ($r['title'] ?? '')) !== '' || trim((string) ($r['text'] ?? '')) !== '' || !empty($r['media_id'])))); $rows[] = []; @endphp
          @foreach ($rows as $j => $r)
            <div class="subrow">
              <label for="{{ $fid }}t{{ $j }}">Pasul {{ $j + 1 }} — titlu <input id="{{ $fid }}t{{ $j }}" name="{{ $n }}[items][{{ $j }}][title]" value="{{ $r['title'] ?? '' }}" maxlength="300" {{ $dis }}></label>
              <label for="{{ $fid }}x{{ $j }}">Text <textarea id="{{ $fid }}x{{ $j }}" name="{{ $n }}[items][{{ $j }}][text]" rows="2" {{ $dis }}>{{ $r['text'] ?? '' }}</textarea></label>
              <div><label for="{{ $fid }}m{{ $j }}">Imagine (opțional)</label>
                @include('admin.partials.media-picker', ['name' => $n."[items][$j][media_id]", 'value' => $r['media_id'] ?? '', 'id' => $fid.'m'.$j, 'item' => $media->firstWhere('id', (int) ($r['media_id'] ?? 0)), 'kind' => 'imagini', 'multi' => false])</div>
            </div>
          @endforeach
          <p class="hint">Rândurile goale sunt ignorate. Pentru a scoate un pas, goliți câmpurile lui.</p>
          @if ($canEdit)<button class="btn" name="op" value="row:{{ $i }}" formnovalidate>+ Rând nou</button>@endif
          @break
      @endswitch
      @if ($canEdit)
      <p class="block-actions">
        <button class="btn" name="op" value="up:{{ $i }}" formnovalidate @disabled($i === 0) aria-label="Mută secțiunea {{ $i + 1 }} mai sus">↑ Sus</button>
        <button class="btn" name="op" value="down:{{ $i }}" formnovalidate @disabled($last) aria-label="Mută secțiunea {{ $i + 1 }} mai jos">↓ Jos</button>
        <button class="btn danger" name="op" value="remove:{{ $i }}" formnovalidate aria-label="Elimină secțiunea {{ $i + 1 }}">Elimină</button>
      </p>
      @endif
    </fieldset>
  @endforeach

  @if ($canEdit)
  <div class="block-add" role="group" aria-label="Adaugă secțiune">
    <span>Adaugă secțiune:</span>
    @foreach ($types as $k => $label)<button class="btn" name="op" value="add:{{ $k }}" formnovalidate>+ {{ $label }}</button>@endforeach
  </div>
  <div class="form-actions"><button class="btn primary" name="op" value="save">Salvează ciorna</button></div>
  <p class="hint">Salvarea creează o versiune nouă, vizibilă doar în panou și prin legătura de previzualizare. Site-ul public se schimbă numai la publicare.</p>
  @endif
</form>

<h2 id="versiuni">Versiuni</h2>
@error('publish_at')<p class="flash err">{{ $message }}</p>@enderror
<div class="table-wrap"><table>
  <thead><tr><th>Versiune</th><th>Stare</th><th>Origine</th><th>Autor</th><th>Creată</th><th>Acțiuni</th></tr></thead>
  <tbody>
  @foreach ($versions as $v)
    <tr @if ($current && $v->id === $current->id) aria-current="true" class="is-current" @endif>
      <td data-label="Versiune">v{{ $v->version }}</td>
      <td data-label="Stare"><span class="badge {{ $statuses[$v->status][1] ?? '' }}">{{ $statuses[$v->status][0] ?? $v->status }}</span>
        @if ($v->status === 'programat' && $v->publish_at)<br>{{ $v->publish_at->timezone($tz)->format('d.m.Y H:i') }}@endif</td>
      <td data-label="Origine">{{ $v->origin === 'import' ? 'import' : 'editor' }}</td>
      <td data-label="Autor">{{ $users[$v->created_by] ?? '—' }}</td>
      <td data-label="Creată">{{ $v->created_at?->timezone($tz)->format('d.m.Y H:i') }}</td>
      <td class="version-actions">
        <a href="{{ route('admin.pages.edit', [$page, 'versiune' => $v->id]) }}#sectiuni">Deschide</a>
        <a href="{{ route('admin.pages.preview', [$page, $v]) }}" target="_blank" rel="noopener">Previzualizare</a>
        @if ($canEdit && (! $latest || $v->id !== $latest->id))
          <form method="post" action="{{ route('admin.pages.restore', [$page, $v]) }}">@csrf<button class="btn link">Restaurează ca ciornă</button></form>
        @endif
        @if ($canPublish)
          @if ($v->status !== 'publicat')
            <form method="post" action="{{ route('admin.pages.publish', [$page, $v]) }}" data-confirm="Publicați versiunea {{ $v->version }}? Va înlocui imediat conținutul de pe site.">@csrf<button class="btn link">Publică acum</button></form>
          @endif
          @if ($v->status === 'programat')
            <form method="post" action="{{ route('admin.pages.unschedule', [$page, $v]) }}">@csrf<button class="btn link danger">Anulează programarea</button></form>
          @elseif ($v->status !== 'publicat')
            <form method="post" action="{{ route('admin.pages.schedule', [$page, $v]) }}" class="inline-form">@csrf
              <label class="sr-only" for="at{{ $v->id }}">Data și ora publicării versiunii {{ $v->version }}</label>
              <input id="at{{ $v->id }}" type="datetime-local" name="publish_at" required min="{{ now($tz)->format('Y-m-d\TH:i') }}"><button class="btn link">Programează</button></form>
          @endif
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table></div>
<p class="hint">Orele sunt în fusul orar al României. Legătura de previzualizare este valabilă 24 de ore și poate fi trimisă și unei persoane fără cont.</p>
@if ($canPublish && $page->published_version_id)
<form method="post" action="{{ route('admin.pages.unpublish', $page) }}" data-confirm="Retrageți pagina de pe site? Adresa ei nu va mai fi accesibilă public.">@csrf<button class="btn danger">Retrage pagina de pe site</button></form>
@endif
@endsection
