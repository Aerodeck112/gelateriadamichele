@extends('admin.layout')
@section('title', 'Fișier #'.$m->id)
@section('actions')<a class="btn" href="{{ route('admin.media.index') }}">Înapoi la bibliotecă</a>@endsection
@section('content')
@php $url = \App\Domain\Content\Services\MediaService::url($m->path); $fx = old('focal_x', (float) $m->focal_x); $fy = old('focal_y', (float) $m->focal_y); @endphp
<div class="grid2"><div>
<form method="post" action="{{ route('admin.media.update', $m) }}" class="form wide">@csrf @method('put')
  @if ($m->isImage())
    <div class="field">
      <span class="focal" data-focal>
        <img src="{{ $url }}" alt="{{ $m->alt }}" @if ($m->width) width="{{ $m->width }}" height="{{ $m->height }}" @endif>
        <span class="focal-dot" data-focal-dot style="left: {{ $fx * 100 }}%; top: {{ $fy * 100 }}%" aria-hidden="true"></span>
      </span>
      <p class="hint">Punctul focal este zona care rămâne vizibilă când imaginea este decupată. Faceți clic pe imagine sau scrieți valorile mai jos.</p>
    </div>
    <div class="filters">
      <label for="focal_x">Punct focal orizontal (0 = stânga, 1 = dreapta) <input id="focal_x" name="focal_x" type="number" min="0" max="1" step="0.01" value="{{ $fx }}" required data-focal-x @disabled(!$canEdit)></label>
      <label for="focal_y">Punct focal vertical (0 = sus, 1 = jos) <input id="focal_y" name="focal_y" type="number" min="0" max="1" step="0.01" value="{{ $fy }}" required data-focal-y @disabled(!$canEdit)></label>
    </div>
  @else
    <input type="hidden" name="focal_x" value="{{ $fx }}"><input type="hidden" name="focal_y" value="{{ $fy }}">
    @if (str_starts_with($m->mime, 'video/'))<video controls preload="metadata" src="{{ $url }}" style="max-width:100%"></video>@else<p><a href="{{ $url }}" target="_blank" rel="noopener">Deschide fișierul</a></p>@endif
  @endif
  <div class="field @error('alt') has-error @enderror"><label for="alt">Text alternativ</label>
    <input id="alt" name="alt" value="{{ old('alt', $m->alt) }}" maxlength="500" @disabled(!$canEdit)>
    <p class="hint">Descrie ce se vede în imagine, pentru cititoare de ecran și motoare de căutare. Nu inventați detalii care nu se văd.</p>@error('alt')<p class="error">{{ $message }}</p>@enderror</div>
  @if ($m->isImage())<label class="check"><input type="checkbox" name="decorative" value="1" @checked(!$m->needs_review && !$m->alt) @disabled(!$canEdit)> Imagine pur decorativă (fără text alternativ)</label>@endif
  <div class="field"><label for="caption">Legendă</label><input id="caption" name="caption" value="{{ old('caption', $m->caption) }}" maxlength="500" @disabled(!$canEdit)></div>
  <div class="field"><label for="credit">Credit foto</label><input id="credit" name="credit" value="{{ old('credit', $m->credit) }}" maxlength="255" @disabled(!$canEdit)></div>
  @if ($canEdit)<div class="form-actions"><button class="btn primary">Salvează</button></div>@endif
</form>
</div><div>
<div class="section"><h2>Detalii</h2><dl class="meta">
  <dt>Nume inițial</dt><dd>{{ $m->original_name ?? '—' }}</dd>
  <dt>Tip</dt><dd>{{ $m->mime }}</dd>
  <dt>Mărime</dt><dd>{{ number_format($m->bytes / 1024, 0, ',', '.') }} KB</dd>
  @if ($m->width)<dt>Dimensiuni</dt><dd>{{ $m->width }} × {{ $m->height }} px</dd>@endif
  <dt>Variante</dt><dd>{{ count($m->variants ?? []) }}</dd>
  <dt>Încărcat</dt><dd>{{ $m->created_at?->format('d.m.Y H:i') }}</dd>
  @if ($m->source_url)<dt>Sursă import</dt><dd style="word-break:break-all">{{ $m->source_url }}</dd>@endif
  <dt>Adresă</dt><dd style="word-break:break-all"><a href="{{ $url }}" target="_blank" rel="noopener">{{ $m->path }}</a></dd>
</dl></div>
<div class="section"><h2>Unde este folosit</h2>
  @if ($usage)<ul>@foreach ($usage as [$label, $link])<li>@if ($link)<a href="{{ $link }}">{{ $label }}</a>@else{{ $label }}@endif</li>@endforeach</ul>
  <p class="hint">Fișierul poate fi șters numai după ce este scos din locurile de mai sus.</p>
  @else<p class="hint">Nu este folosit în pagini (versiunea publică, programată sau ultima ciornă), galerii, locații, arome sau setări.</p>
    @if ($canEdit)<form method="post" action="{{ route('admin.media.destroy', $m) }}" data-confirm="Ștergeți definitiv acest fișier și variantele lui?">@csrf @method('delete')<button class="btn danger">Șterge fișierul</button></form>@endif
  @endif
</div>
</div></div>
@endsection
