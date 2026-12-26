@props(['media', 'sizes' => '100vw', 'priority' => false, 'alt' => null])
@php
  $v = collect($media->variants ?? []);
  $set = fn ($fmt) => $v->where('format', $fmt)->sortBy('w')->map(fn ($x) => \App\Domain\Content\Services\MediaService::url($x['path']).' '.$x['w'].'w')->implode(', ');
  $fallback = $v->where('format', 'jpg')->sortBy('w')->last() ?? null;
@endphp
<picture>
  @if ($set('avif'))<source type="image/avif" srcset="{{ $set('avif') }}" sizes="{{ $sizes }}">@endif
  @if ($set('webp'))<source type="image/webp" srcset="{{ $set('webp') }}" sizes="{{ $sizes }}">@endif
  <img {{ $attributes }} src="{{ \App\Domain\Content\Services\MediaService::url($fallback['path'] ?? $media->path) }}" alt="{{ $alt ?? $media->alt ?? '' }}"
    @if ($media->width) width="{{ $media->width }}" height="{{ $media->height }}" @endif
    style="object-position: {{ $media->focal_x * 100 }}% {{ $media->focal_y * 100 }}%"
    @if ($priority) fetchpriority="high" decoding="sync" @else loading="lazy" decoding="async" @endif>
</picture>
