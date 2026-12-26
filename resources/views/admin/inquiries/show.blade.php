@extends('admin.layout')
@section('title', 'Cerere '.$i->reference)
@section('content')
@php $can = auth()->user()->allows('cereri.editeaza') && !$i->anonymized_at; @endphp
<div class="grid2"><div>
<div class="section"><dl class="meta">
  <dt>Stare</dt><dd>{{ $statuses[$i->status] }}@if ($i->lost_reason) — {{ $i->lost_reason }}@endif</dd>
  <dt>Tip</dt><dd>{{ $i->type }}</dd><dt>Primită</dt><dd>{{ $i->created_at->format('d.m.Y H:i') }}</dd>
  <dt>Nume</dt><dd>{{ $i->name }}</dd><dt>E-mail</dt><dd>{{ $i->email }}</dd><dt>Telefon</dt><dd>{{ $i->phone ?? '—' }}</dd>
  @if ($i->type === 'eveniment')<dt>Tip eveniment</dt><dd>{{ $i->event_type }}</dd><dt>Data</dt><dd>{{ $i->event_date?->format('d.m.Y') }}</dd><dt>Localitate</dt><dd>{{ $i->event_city }}</dd><dt>Invitați (estimat)</dt><dd>{{ $i->guests }}</dd><dt>Preferințe</dt><dd style="white-space:pre-line">{{ $i->preferences ?? '—' }}</dd>@endif
  <dt>Mesaj</dt><dd style="white-space:pre-line">{{ $i->message ?? '—' }}</dd>
  <dt>Acord marketing</dt><dd>{{ $i->marketing_consent ? 'Da (opțional, separat)' : 'Nu' }}</dd>
  <dt>Notificare e-mail</dt><dd>{{ ['in_asteptare' => 'în așteptare', 'trimis' => 'trimisă', 'esuat' => 'eșuată', 'se_trimite' => 'se trimite'][$i->notification_status] }} ({{ $i->notification_attempts }} încercări)@if ($i->notification_error) — {{ $i->notification_error }}@endif
    @if ($can && $i->notification_status !== 'trimis')<form method="post" action="{{ route('admin.inquiries.notify', $i) }}" style="display:inline">@csrf<button class="btn link">Retrimite acum</button></form>@endif</dd>
  @if ($i->customer)<dt>Client</dt><dd>{{ $i->customer->name }} · {{ $i->customer->inquiries->count() }} cereri în total</dd>@endif
</dl></div>
<div class="section"><h2>Istoric și activități</h2>
<ul class="timeline">@foreach ($i->activities->sortByDesc('id') as $a)<li><time>{{ $a->created_at->format('d.m.Y H:i') }}</time> · <strong>{{ $a->type }}</strong>@if ($a->user) · {{ $a->user->name }}@endif<br>{{ $a->body }}</li>@endforeach</ul></div>
<div class="section"><h2>Oferte</h2>
@forelse ($i->offers as $o)<p><a href="{{ route('admin.offers.pdf', $o) }}" target="_blank" rel="noopener">{{ $o->number }} (PDF)</a> — {{ $o->total }} lei · {{ $o->created_at->format('d.m.Y') }}</p>@empty<p class="hint">Nicio ofertă generată.</p>@endforelse
@if ($can)
<form method="post" action="{{ route('admin.inquiries.offer', $i) }}">@csrf
  <div class="table-wrap"><table><thead><tr><th>Descriere</th><th>Cantitate</th><th>Preț unitar (lei)</th><th></th></tr></thead><tbody id="offer-lines">
  <tr><td><input name="lines[0][descriere]" required aria-label="Descriere"></td><td><input name="lines[0][cantitate]" inputmode="decimal" size="6" required aria-label="Cantitate"></td><td><input name="lines[0][pret_unitar]" inputmode="decimal" size="8" required aria-label="Preț unitar"></td><td></td></tr>
  </tbody></table></div>
  <template id="offer-tpl"><tr><td><input name="lines[__i__][descriere]" required aria-label="Descriere"></td><td><input name="lines[__i__][cantitate]" inputmode="decimal" size="6" required aria-label="Cantitate"></td><td><input name="lines[__i__][pret_unitar]" inputmode="decimal" size="8" required aria-label="Preț unitar"></td><td><button type="button" class="btn link danger" data-remove-row>Elimină</button></td></tr></template>
  <p><button type="button" class="btn" data-add-row="offer-tpl" data-target="offer-lines">+ Linie</button></p>
  <div class="filters"><label>Valabilă până la <input type="date" name="valid_until"></label><label>Observații <input name="notes" maxlength="2000"></label><button class="btn primary">Generează oferta PDF</button></div>
</form>@endif</div>
</div><div>
@if ($can)
<form method="post" action="{{ route('admin.inquiries.update', $i) }}" class="section">@csrf @method('put')
  <h2>Gestionare</h2>
  <div class="field"><label>Stare</label><select name="status">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected($i->status === $k)>{{ $l }}</option>@endforeach</select></div>
  <div class="field"><label>Motiv (dacă este pierdută)</label><input name="lost_reason" value="{{ $i->lost_reason }}"></div>
  <div class="field"><label>Responsabil</label><select name="assigned_to"><option value="">—</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected($i->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
  <div class="field"><label>Termen</label><input type="date" name="due_on" value="{{ $i->due_on?->toDateString() }}"></div>
  <div class="field"><label>Activitate nouă</label><select name="note_type"><option value="nota">Notiță</option><option value="apel">Apel</option><option value="email">E-mail</option></select><textarea name="note" rows="3"></textarea></div>
  <button class="btn primary">Salvează</button>
</form>
@endif
@if (auth()->user()->allows('cereri.anonimizeaza') && !$i->anonymized_at)
<form method="post" action="{{ route('admin.inquiries.anonymize', $i) }}" class="section" data-confirm="Anonimizați ireversibil datele personale din această cerere?">@csrf
  <h2>Protecția datelor</h2><p class="hint">Elimină numele, contactul și mesajul; păstrează tipul, data și starea pentru statistică.</p><button class="btn danger">Anonimizează</button></form>
@endif
</div></div>
@endsection
