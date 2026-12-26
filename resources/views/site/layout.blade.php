@php
  use App\Domain\Content\Services\StructuredData as SD;
  $title = ($meta['title'] ?? null) ? $meta['title'].' | '.$org['name'] : $org['name'].' — înghețată artizanală în '.$org['city'];
  $description = $meta['description'] ?? ($descriptionDefault ?? 'Gelaterie artizanală în '.$org['city'].'. Arome, locații, program și evenimente.');
  $canonical = url($meta['path'] ?? '/');
  $social = $site->media($org['social_media_id'] ?? null);
  $logo = $site->media($org['logo_media_id'] ?? null);
  $ld = array_values(array_filter(array_merge([SD::organization($org), SD::website($org), SD::breadcrumbs($meta['crumbs'] ?? [])], $jsonLd ?? [])));
  $analytics = $site->get('analytics');
  $fonts = \Illuminate\Support\Facades\Vite::asset('resources/css/site.css');
@endphp
<!doctype html>
<html lang="ro" @if ($theme) data-theme="{{ $theme->code }}" style="--accent: {{ $theme->settings['accent'] ?? '' }}" @endif>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
@if (!empty($meta['noindex']))<meta name="robots" content="noindex, nofollow">@endif
<meta property="og:type" content="website"><meta property="og:locale" content="ro_RO"><meta property="og:site_name" content="{{ $org['name'] }}">
<meta property="og:title" content="{{ $title }}"><meta property="og:description" content="{{ $description }}"><meta property="og:url" content="{{ $canonical }}">
@if ($social)<meta property="og:image" content="{{ \App\Domain\Content\Services\MediaService::url($social->path) }}"><meta name="twitter:card" content="summary_large_image">@endif
@if ($analytics['gsc_verification'])<meta name="google-site-verification" content="{{ $analytics['gsc_verification'] }}">@endif
@if ($analytics['bing_verification'])<meta name="msvalidate.01" content="{{ $analytics['bing_verification'] }}">@endif
<meta name="theme-color" content="#f6efe2">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
@stack('preload')
@vite(['resources/css/site.css', 'resources/js/site.js'])
@foreach ($ld as $block)<script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endforeach
</head>
<body @if ($analytics['ga4_id']) data-ga4="{{ $analytics['ga4_id'] }}" @endif>
<a class="skip" href="#continut">Sari la conținut</a>
@if (!empty($preview))<p class="preview-bar" role="status">Previzualizare — această versiune nu este publicată.</p>@endif
@if ($theme && !empty($theme->settings['message']))<p class="season-bar">{{ $theme->settings['message'] }}</p>@endif
<header class="site-header">
  <a class="logo" href="/" aria-label="{{ $org['name'] }} — acasă">
    @if ($logo)<img src="{{ \App\Domain\Content\Services\MediaService::url($logo->path) }}" alt="{{ $org['name'] }}" width="{{ $logo->width ?? 160 }}" height="{{ $logo->height ?? 48 }}">
    @else<span class="logo-text">Gelateria <em>da Michele</em></span>@endif
  </a>
  <nav class="main-nav" aria-label="Navigație principală">
    <ul>@foreach ($site->get('meniu') as [$label, $href])<li><a href="{{ $href }}" @if (($meta['path'] ?? '') === $href) aria-current="page" @endif>{{ $label }}</a></li>@endforeach</ul>
  </nav>
  <a class="btn btn-primary header-cta" href="/locatii" data-track="traseu_header">Găsește o gelaterie</a>
</header>
<main id="continut">
@if (!empty($meta['crumbs']))
<nav class="crumbs" aria-label="Fir de navigare"><ol><li><a href="/">Acasă</a></li>@foreach ($meta['crumbs'] as [$name, $path])<li>@if ($loop->last)<span aria-current="page">{{ $name }}</span>@else<a href="{{ $path }}">{{ $name }}</a>@endif</li>@endforeach</ol></nav>
@endif
@yield('content')
</main>
<footer class="site-footer">
  <div class="footer-grid">
    <div><p class="logo-text">Gelateria <em>da Michele</em></p><p>{{ $org['legal_name'] }}<br>{{ $org['city'] }}</p>
      @if ($org['email'])<p><a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a></p>@endif
      @if ($org['phone'])<p><a href="tel:{{ preg_replace('/[^+\d]/', '', $org['phone']) }}" data-track="apel">{{ $org['phone'] }}</a></p>@endif</div>
    <nav aria-label="Subsol"><ul>@foreach ($site->get('meniu') as [$label, $href])<li><a href="{{ $href }}">{{ $label }}</a></li>@endforeach</ul></nav>
    <div><ul>
      @foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'review_url' => 'Lasă o recenzie'] as $k => $label)@if ($org[$k])<li><a href="{{ $org[$k] }}" rel="noopener me">{{ $label }}</a></li>@endif @endforeach
      <li><a href="/politica-de-confidentialitate">Politica de confidențialitate</a></li><li><a href="/politica-cookie">Politica de cookie-uri</a></li>
      @if ($analytics['ga4_id'])<li><button type="button" class="linklike" data-consent-open>Preferințe cookie</button></li>@endif
    </ul></div>
  </div>
  <p class="copyright">© {{ date('Y') }} {{ $org['legal_name'] }}@if ($org['credit']) · @if ($org['credit_url'])<a href="{{ $org['credit_url'] }}" rel="noopener">{{ $org['credit'] }}</a>@else{{ $org['credit'] }}@endif @endif</p>
</footer>
<a class="route-fab" href="/locatii" data-track="traseu_mobil">Traseu spre gelaterie</a>
@if ($analytics['ga4_id'])
<div class="consent" hidden role="dialog" aria-label="Cookie-uri pentru statistici"><p>Folosim statistici anonime (Google Analytics) doar cu acordul dumneavoastră. <a href="/politica-cookie">Detalii</a></p>
<button type="button" class="btn" data-consent="nu">Refuz</button><button type="button" class="btn btn-primary" data-consent="da">Accept</button></div>
@endif
</body>
</html>
