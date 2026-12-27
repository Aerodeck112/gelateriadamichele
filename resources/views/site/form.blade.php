@extends('site.layout')
@php $ev = $type === 'eveniment'; $descriptionDefault = $ev ? 'Gelato artizanal pentru evenimente în Mureș: cereți o ofertă de la Gelateria da Michele.' : 'Contact Gelateria da Michele, '.$org['city'].'.'; @endphp
@section('pagehero')<h1>{{ $ev ? 'Gelato pentru evenimente' : 'Contact' }}</h1>@endsection
@section('content')
<div class="wrap narrow page">
  @if ($page)<div class="prose">@include('site.partials.sections', ['sections' => collect($page['sections'])->map(fn ($s) => $s + ['media' => null])->all()])</div>@endif
  @unless ($ev)<p>@if ($org['email'])E-mail: <a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a><br>@endif @if ($org['phone'])Telefon: <a href="tel:{{ preg_replace('/[^+\d]/', '', $org['phone']) }}" data-track="apel">{{ $org['phone'] }}</a>@endif</p>@endunless
  <section id="formular" aria-labelledby="h-form">
  @if ($sent)
    <div class="notice ok" role="status" tabindex="-1" data-track-now="trimitere_confirmata" data-track-label="{{ $type }}">
      <h2 id="h-form">Am primit cererea dumneavoastră</h2>
      <p>Număr de referință: <strong>{{ $sent }}</strong>. Vă răspundem cât mai curând.</p>
    </div>
  @else
    <h2 id="h-form">{{ $ev ? 'Cere o ofertă' : 'Scrie-ne' }}</h2>
    @if ($errors->any())<div class="notice err" role="alert"><p>Vă rugăm corectați câmpurile marcate.</p></div>@endif
    <form method="post" action="{{ $ev ? '/evenimente' : '/contact' }}#formular" class="form" novalidate>
      @csrf
      <input type="hidden" name="idempotency_key" value="{{ $key }}"><input type="hidden" name="stamp" value="{{ $stamp }}">
      <p class="hp" aria-hidden="true"><label>Nu completați acest câmp <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
      @php $field = function ($name, $label, $type = 'text', $required = true, $attrs = '') use ($errors) {
        $err = $errors->first($name);
        return '<p class="field'.($err ? ' has-error' : '').'"><label for="f-'.$name.'">'.e($label).($required ? ' <span aria-hidden="true">*</span>' : ' <span class="optional">(opțional)</span>').'</label>'
          .'<input id="f-'.$name.'" type="'.$type.'" name="'.$name.'" value="'.e(old($name)).'" '.($required ? 'required ' : '').$attrs.($err ? ' aria-invalid="true" aria-describedby="e-'.$name.'"' : '').'>'
          .($err ? '<span class="error" id="e-'.$name.'">'.e($err).'</span>' : '').'</p>';
      }; @endphp
      {!! $field('name', 'Nume', 'text', true, 'autocomplete="name" maxlength="120"') !!}
      {!! $field('email', 'E-mail', 'email', true, 'autocomplete="email"') !!}
      {!! $field('phone', 'Telefon', 'tel', false, 'autocomplete="tel"') !!}
      @if ($ev)
        {!! $field('event_type', 'Tipul evenimentului', 'text', true, 'maxlength="80" placeholder="nuntă, botez, eveniment de firmă…"') !!}
        {!! $field('event_date', 'Data evenimentului', 'date', true, 'min="'.now()->addDay()->toDateString().'"') !!}
        {!! $field('event_city', 'Localitatea', 'text', true, 'maxlength="120"') !!}
        {!! $field('guests', 'Număr estimativ de invitați', 'number', true, 'min="1" max="5000" inputmode="numeric"') !!}
        <p class="field"><label for="f-preferences">Preferințe <span class="optional">(opțional)</span></label><textarea id="f-preferences" name="preferences" rows="3" maxlength="2000">{{ old('preferences') }}</textarea></p>
      @endif
      <p class="field @error('message') has-error @enderror"><label for="f-message">Mesaj @if (!$ev)<span aria-hidden="true">*</span>@else<span class="optional">(opțional)</span>@endif</label>
        <textarea id="f-message" name="message" rows="5" maxlength="4000" @if (!$ev) required @endif>{{ old('message') }}</textarea>@error('message')<span class="error">{{ $message }}</span>@enderror</p>
      <p class="field check @error('privacy') has-error @enderror"><label><input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))> Am citit <a href="/politica-de-confidentialitate">politica de confidențialitate</a> și sunt de acord să fiu contactat(ă) pentru această cerere. <span aria-hidden="true">*</span></label>@error('privacy')<span class="error">{{ $message }}</span>@enderror</p>
      <p class="field check"><label><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent'))> Doresc să primesc ocazional noutăți și oferte. <span class="optional">(opțional)</span></label></p>
      <p><button class="btn btn-primary">{{ $ev ? 'Trimite cererea' : 'Trimite mesajul' }}</button></p>
    </form>
  @endif
  </section>
</div>
@endsection
