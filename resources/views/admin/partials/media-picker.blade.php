{{-- Selector de fișier media. Parametri: name, value, id (opțional), kind ('imagini' | 'video'), multi (listă de id-uri), item (Media preîncărcat, opțional). --}}
@php
  $multi = $multi ?? false; $kind = $kind ?? 'imagini';
  $pid = $id ?? 'mp_'.trim(preg_replace('/\W+/', '_', $name), '_');
  $picked = $multi ? null : (($item ?? null) ?: ($value ? \App\Domain\Content\Models\Media::find((int) $value) : null));
@endphp
<div class="picker" data-picker data-url="{{ route('admin.media.picker', ['tip' => $kind]) }}" @if ($multi) data-multi @endif>
  <span class="picker-thumb" data-picker-thumb>@if ($picked?->thumbUrl())<img src="{{ $picked->thumbUrl() }}" alt="">@endif</span>
  <span class="picker-body">
    @if ($multi)
      <input id="{{ $pid }}" name="{{ $name }}" value="{{ $value }}" data-picker-input inputmode="numeric" placeholder="ex. 12, 15" aria-describedby="{{ $pid }}_h">
    @else
      <input id="{{ $pid }}" type="number" min="1" step="1" name="{{ $name }}" value="{{ $value }}" data-picker-input aria-describedby="{{ $pid }}_h">
    @endif
    <button type="button" class="btn" data-picker-open hidden>Alege din bibliotecă</button>
    @unless ($multi)<button type="button" class="btn link" data-picker-clear hidden>Golește</button>@endunless
    <span class="hint" id="{{ $pid }}_h" data-picker-label>@if ($picked)#{{ $picked->id }} · {{ $picked->alt ?: $picked->original_name }}@elseif ($value && ! $multi)Fișierul #{{ $value }} nu există în bibliotecă.@else{{ $multi ? 'Numerele fișierelor din biblioteca media, separate prin virgulă.' : 'Numărul fișierului din biblioteca media.' }}@endif</span>
  </span>
</div>
