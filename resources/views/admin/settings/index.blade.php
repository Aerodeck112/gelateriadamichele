@extends('admin.layout')
@section('title', 'Setări site')
@section('content')
@php
  // După o validare eșuată, numai grupul trimis își păstrează valorile introduse.
  $val = fn (string $g, string $k) => $failed === $g ? old($k) : ($values[$g][$k] ?? null);
  $dis = $canEdit ? '' : 'disabled';
  $text = function (string $g, string $k, string $label, array $o = []) use ($val, $dis, $failed, $errors) {
      $id = $g.'_'.$k; $err = $failed === $g ? $errors->first($k) : '';
      return '<div class="field'.($err ? ' has-error' : '').'"><label for="'.$id.'">'.e($label).(! empty($o['required']) ? ' <span aria-hidden="true">*</span>' : '').'</label>'
        .'<input id="'.$id.'" name="'.$k.'" type="'.($o['type'] ?? 'text').'" value="'.e($val($g, $k)).'" '.(! empty($o['required']) ? 'required ' : '').($o['attrs'] ?? '').' '.$dis.'>'
        .(isset($o['hint']) ? '<p class="hint">'.e($o['hint']).'</p>' : '').($err ? '<p class="error">'.e($err).'</p>' : '').'</div>';
  };
@endphp
<nav class="filters" aria-label="Grupuri de setări">@foreach ($groups as $k => $label)<a class="btn" href="#{{ $k }}">{{ $label }}</a>@endforeach</nav>
@unless ($canEdit)<p class="mode-banner">Aveți drept de vizualizare; setările nu pot fi modificate din acest cont.</p>@endunless

<form method="post" action="{{ route('admin.settings.save', 'organizatie') }}" class="form" id="organizatie">@csrf
  <h2>Organizație</h2>
  {!! $text('organizatie', 'name', 'Nume afișat', ['required' => true, 'attrs' => 'maxlength="120"']) !!}
  {!! $text('organizatie', 'legal_name', 'Denumire juridică', ['attrs' => 'maxlength="200"']) !!}
  {!! $text('organizatie', 'city', 'Localitate', ['required' => true, 'attrs' => 'maxlength="120"']) !!}
  {!! $text('organizatie', 'email', 'E-mail public', ['type' => 'email']) !!}
  {!! $text('organizatie', 'phone', 'Telefon public', ['attrs' => 'maxlength="40"']) !!}
  {!! $text('organizatie', 'hours_text', 'Text program (subsol)', ['attrs' => 'maxlength="300"', 'hint' => 'Lăsați gol dacă programul diferă între locații: subsolul va trimite la pagina Locații.']) !!}
  {!! $text('organizatie', 'facebook', 'Facebook', ['type' => 'url', 'attrs' => 'placeholder="https://…"']) !!}
  {!! $text('organizatie', 'instagram', 'Instagram', ['type' => 'url', 'attrs' => 'placeholder="https://…"']) !!}
  {!! $text('organizatie', 'tiktok', 'TikTok', ['type' => 'url', 'attrs' => 'placeholder="https://…"']) !!}
  {!! $text('organizatie', 'review_url', 'Link recenzii', ['type' => 'url', 'attrs' => 'placeholder="https://…"']) !!}
  <div class="field @if ($failed === 'organizatie') @error('logo_media_id') has-error @enderror @endif"><label for="org_logo">Logo</label>
    @include('admin.partials.media-picker', ['name' => 'logo_media_id', 'value' => $val('organizatie', 'logo_media_id'), 'id' => 'org_logo', 'kind' => 'imagini', 'multi' => false])
    @if ($failed === 'organizatie') @error('logo_media_id')<p class="error">{{ $message }}</p>@enderror @endif</div>
  <div class="field @if ($failed === 'organizatie') @error('social_media_id') has-error @enderror @endif"><label for="org_social">Imagine pentru distribuire pe rețele sociale</label>
    @include('admin.partials.media-picker', ['name' => 'social_media_id', 'value' => $val('organizatie', 'social_media_id'), 'id' => 'org_social', 'kind' => 'imagini', 'multi' => false])
    <p class="hint">Recomandat 1200 × 630 px.</p>@if ($failed === 'organizatie') @error('social_media_id')<p class="error">{{ $message }}</p>@enderror @endif</div>
  {!! $text('organizatie', 'credit', 'Realizator site (subsol)', ['attrs' => 'maxlength="120"']) !!}
  {!! $text('organizatie', 'credit_url', 'Link realizator', ['type' => 'url', 'attrs' => 'placeholder="https://…"']) !!}
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează organizația</button></div>@endif
</form>

@php
  $menuRows = $failed === 'meniu' ? collect(old('rows', []))->map(fn ($r) => [$r['label'] ?? '', $r['href'] ?? '', $r['pos'] ?? ''])->all()
      : collect($values['meniu'])->values()->map(fn ($r, $i) => [$r[0] ?? '', $r[1] ?? '', ($i + 1) * 10])->all();
  if ($failed !== 'meniu') { $menuRows[] = ['', '', '']; $menuRows[] = ['', '', '']; }
@endphp
<form method="post" action="{{ route('admin.settings.save', 'meniu') }}" class="form" id="meniu">@csrf
  <h2>Meniu</h2>
  <div class="table-wrap"><table><thead><tr><th>Ordine</th><th>Etichetă</th><th>Legătură</th></tr></thead><tbody>
  @foreach ($menuRows as $i => [$label, $href, $pos])
    <tr><td><input type="number" min="0" max="999" name="rows[{{ $i }}][pos]" value="{{ $pos }}" style="width:5.5em" aria-label="Ordinea rândului {{ $i + 1 }}" {{ $dis }}></td>
      <td><input name="rows[{{ $i }}][label]" value="{{ $label }}" maxlength="60" aria-label="Eticheta rândului {{ $i + 1 }}" {{ $dis }}></td>
      <td><input name="rows[{{ $i }}][href]" value="{{ $href }}" maxlength="300" placeholder="/pagina" aria-label="Legătura rândului {{ $i + 1 }}" {{ $dis }}>
        @if ($failed === 'meniu') @error("rows.$i.href")<p class="error">{{ $message }}</p>@enderror @endif</td></tr>
  @endforeach
  </tbody></table></div>
  @if ($failed === 'meniu') @error('rows')<p class="error">{{ $message }}</p>@enderror @endif
  <p class="hint">Rândurile se afișează în ordinea crescătoare a numărului. Pentru a scoate un rând, goliți eticheta. Legătura începe cu „/” (pagină a site-ului) sau „https://”. După salvare apar din nou rânduri goale pentru adăugare.</p>
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează meniul</button></div>@endif
</form>

<form method="post" action="{{ route('admin.settings.save', 'hero') }}" class="form" id="hero">@csrf
  <h2>Prima secțiune (hero)</h2>
  {!! $text('hero', 'title', 'Titlu', ['required' => true, 'attrs' => 'maxlength="120"']) !!}
  {!! $text('hero', 'text', 'Text', ['attrs' => 'maxlength="300"']) !!}
  <div class="field"><label for="hero_media">Imagine de fundal</label>
    @include('admin.partials.media-picker', ['name' => 'media_id', 'value' => $val('hero', 'media_id'), 'id' => 'hero_media', 'kind' => 'imagini', 'multi' => false])
    @if ($failed === 'hero') @error('media_id')<p class="error">{{ $message }}</p>@enderror @endif</div>
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează secțiunea</button></div>@endif
</form>

<form method="post" action="{{ route('admin.settings.save', 'acasa') }}" class="form" id="acasa">@csrf
  <h2>Pagina principală</h2>
  {!! $text('acasa', 'statement_eyebrow', 'Declarație — supratitlu', ['attrs' => 'maxlength="120"']) !!}
  {!! $text('acasa', 'statement', 'Declarație — text', ['attrs' => 'maxlength="300"']) !!}
  {!! $text('acasa', 'since', 'Anul în care a pornit gelateria', ['type' => 'number', 'attrs' => 'min="1900" max="'.date('Y').'" step="1"', 'hint' => 'Apare pe pagina principală numai dacă este completat. Completați doar anul real, confirmat.']) !!}
  {!! $text('acasa', 'story_eyebrow', '„Povestea noastră” — supratitlu', ['attrs' => 'maxlength="120"']) !!}
  @foreach ([0, 1] as $n)
  <div class="field"><label for="story_media_{{ $n }}">„Povestea noastră” — fotografia {{ $n + 1 }}</label>
    @include('admin.partials.media-picker', ['name' => "story_media[$n]", 'value' => ((array) $val('acasa', 'story_media'))[$n] ?? '', 'id' => 'story_media_'.$n, 'kind' => 'imagini', 'multi' => false])
    @if ($failed === 'acasa') @error("story_media.$n")<p class="error">{{ $message }}</p>@enderror @endif</div>
  @endforeach
  {!! $text('acasa', 'events_eyebrow', '„Evenimente” — supratitlu', ['attrs' => 'maxlength="160"']) !!}
  <div class="field"><label for="acasa_events_text">„Evenimente” — text</label><textarea id="acasa_events_text" name="events_text" rows="3" maxlength="500" {{ $dis }}>{{ $val('acasa', 'events_text') }}</textarea></div>
  @foreach ([0, 1] as $n)
  <div class="field"><label for="events_media_{{ $n }}">„Evenimente” — fotografia {{ $n + 1 }}</label>
    @include('admin.partials.media-picker', ['name' => "events_media[$n]", 'value' => ((array) $val('acasa', 'events_media'))[$n] ?? '', 'id' => 'events_media_'.$n, 'kind' => 'imagini', 'multi' => false])
    @if ($failed === 'acasa') @error("events_media.$n")<p class="error">{{ $message }}</p>@enderror @endif</div>
  @endforeach
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează pagina principală</button></div>@endif
</form>

<form method="post" action="{{ route('admin.settings.save', 'scena') }}" class="form" id="scena">@csrf
  <h2>Scena 3D</h2>
  <label class="check"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($val('scena', 'enabled')) {{ $dis }}> Scena 3D este activă pe pagina principală</label>
  <p class="hint">Dezactivată, pagina afișează varianta statică.</p>
  {!! $text('scena', 'cone_color', 'Culoarea cornetului', ['type' => 'color', 'required' => true]) !!}
  @foreach (['cone_height' => 'Înălțimea cornetului', 'cone_width' => 'Lățimea cornetului', 'waffle_density' => 'Densitatea modelului de vafă', 'scoop_size' => 'Mărimea cupei'] as $k => $label)
    {!! $text('scena', $k, $label, ['required' => true, 'type' => 'number', 'attrs' => 'min="0.5" max="2" step="0.05"', 'hint' => 'Între 0,5 și 2; 1 = proporția de bază.']) !!}
  @endforeach
  {!! $text('scena', 'scoops', 'Număr de cupe', ['required' => true, 'type' => 'number', 'attrs' => 'min="1" max="3" step="1"']) !!}
  <div class="field"><label for="scena-waffle_pattern">Modelul vafei</label>
    <select id="scena-waffle_pattern" name="waffle_pattern" {{ $dis }}>@foreach (['patrat' => 'Pătrate (ca la cornetul real)', 'romb' => 'Romburi'] as $k => $label)<option value="{{ $k }}" @selected($val('scena', 'waffle_pattern') === $k)>{{ $label }}</option>@endforeach</select></div>
  <label class="check"><input type="hidden" name="sleeve" value="0"><input type="checkbox" name="sleeve" value="1" @checked($val('scena', 'sleeve')) {{ $dis }}> Cornetul are manșon de hârtie</label>
  {!! $text('scena', 'sleeve_height', 'Înălțimea manșonului', ['required' => true, 'type' => 'number', 'attrs' => 'min="0.3" max="0.75" step="0.05"', 'hint' => 'Între 0,3 și 0,75 din înălțimea cornetului.']) !!}
  {!! $text('scena', 'sleeve_color', 'Culoarea manșonului', ['type' => 'color', 'required' => true]) !!}
  {!! $text('scena', 'sleeve_band_color', 'Culoarea benzii de pe manșon', ['type' => 'color', 'required' => true]) !!}
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează scena</button></div>@endif
</form>

<form method="post" action="{{ route('admin.settings.save', 'analytics') }}" class="form" id="analytics">@csrf
  <h2>Analiză și verificări</h2>
  {!! $text('analytics', 'ga4_id', 'ID Google Analytics 4', ['attrs' => 'placeholder="G-XXXXXXXXXX" maxlength="22"', 'hint' => 'Cu un ID completat, site-ul afișează bannerul de consimțământ; măsurarea pornește numai după acord.']) !!}
  {!! $text('analytics', 'gsc_verification', 'Cod de verificare Google Search Console', ['attrs' => 'maxlength="100"', 'hint' => 'Doar valoarea atributului „content” din eticheta meta.']) !!}
  {!! $text('analytics', 'bing_verification', 'Cod de verificare Bing Webmaster', ['attrs' => 'maxlength="100"']) !!}
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează</button></div>@endif
</form>

<form method="post" action="{{ route('admin.settings.save', 'crm') }}" class="form" id="crm">@csrf
  <h2>CRM</h2>
  {!! $text('crm', 'retention_months', 'Păstrarea cererilor (luni)', ['required' => true, 'type' => 'number', 'attrs' => 'min="1" max="120" step="1"', 'hint' => 'După această perioadă, cererile pot fi anonimizate.']) !!}
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează</button></div>@endif
</form>
<p class="hint">Temele sezoniere și redirecționările au ecrane proprii: <a href="{{ route('admin.crud.index', 'teme') }}">Teme sezoniere</a>, <a href="{{ route('admin.crud.index', 'redirectionari') }}">Redirecționări</a>.</p>
@endsection
