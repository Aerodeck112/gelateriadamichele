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
<meta name="theme-color" content="#0b2545">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<script>document.documentElement.classList.add('js');addEventListener('pagereveal',function(e){e.viewTransition&&e.viewTransition.finished.catch(function(){})});addEventListener('pageswap',function(e){e.viewTransition&&e.viewTransition.finished.catch(function(){})})</script>
@stack('preload')
@php
  // În producție, foaia de stiluri (≈7 KB comprimat) se include direct în pagină: fără cerere care blochează afișarea.
  $inlineCss = null; $manifestFile = public_path('build/manifest.json');
  if (! is_file(public_path('hot')) && is_file($manifestFile)) {
      $manifest = json_decode(file_get_contents($manifestFile), true);
      $cssPath = public_path('build/'.($manifest['resources/css/site.css']['file'] ?? '-'));
      $inlineCss = is_file($cssPath) ? file_get_contents($cssPath) : null;
  }
@endphp
@if ($inlineCss)
@foreach (['dm-serif-display-latin-400-normal', 'dm-sans-latin-wght-normal'] as $font)@if (preg_match('#url\\((/build/assets/'.$font.'[^)]*\\.woff2)\\)#', $inlineCss, $fm))<link rel="preload" as="font" type="font/woff2" href="{{ $fm[1] }}" crossorigin>
@endif @endforeach
<style>{!! $inlineCss !!}</style>
@vite(['resources/js/site.js'])
@else
@vite(['resources/css/site.css', 'resources/js/site.js'])
@endif
@foreach ($ld as $block)<script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endforeach
</head>
<body @if ($analytics['ga4_id']) data-ga4="{{ $analytics['ga4_id'] }}" @endif>
<a class="skip" href="#continut">Sari la conținut</a>
@if (!empty($preview))<p class="preview-bar" role="status">Previzualizare — această versiune nu este publicată.</p>@endif
@if ($theme && !empty($theme->settings['message']))<p class="season-bar">{{ $theme->settings['message'] }}</p>@endif
@php $menu = $site->get('meniu'); $pageHero = $__env->hasSection('pagehero'); $over = !empty($overHero) || $pageHero; $path = $meta['path'] ?? ''; @endphp
<header class="site-header @if ($over) over @endif">
  <nav class="main-nav" aria-label="Navigație principală">
    <ul>@foreach (array_slice($menu, 0, 5) as [$label, $href])<li><a href="{{ $href }}" @if ($path === $href) aria-current="page" @endif>{{ $label }}</a></li>@endforeach
      @if (count($menu) > 5)<li><details class="more"><summary aria-label="Mai multe pagini"><span aria-hidden="true">⋮</span></summary><ul>@foreach (array_slice($menu, 5) as [$label, $href])<li><a href="{{ $href }}" @if ($path === $href) aria-current="page" @endif>{{ $label }}</a></li>@endforeach</ul></details></li>@endif
    </ul>
  </nav>
  <a class="logo" href="/" @if ($logo) aria-label="{{ $org['name'] }} — acasă" @endif>
    @if ($logo)<img src="{{ \App\Domain\Content\Services\MediaService::url($logo->path) }}" alt="{{ $org['name'] }}" width="{{ $logo->width ?? 250 }}" height="{{ $logo->height ?? 170 }}">
    @else<span class="logo-badge"><small>Înghețată naturală</small><span>Gelateria</span><span>da Michele</span><small>Gelaterie artizanală</small><span class="sr-only"> — acasă</span></span>@endif
  </a>
  <div class="header-end">
    <a class="btn btn-primary header-cta" href="/locatii" data-track="traseu_header">Descoperă locațiile</a>
    <details class="menu"><summary><span class="sr-only">Meniu</span><span class="bars" aria-hidden="true"></span></summary>
      <nav aria-label="Meniu"><ul>@foreach ($menu as [$label, $href])<li><a href="{{ $href }}" @if ($path === $href) aria-current="page" @endif>{{ $label }}</a></li>@endforeach</ul></nav>
    </details>
  </div>
</header>
<main id="continut">
@if ($pageHero)
<header class="page-hero">
  @if (!empty($heroMedia))<div class="page-hero-media" aria-hidden="true"><x-picture :media="$heroMedia" :priority="true" alt="" sizes="100vw" /></div>@endif
  <p class="page-hero-ghost" aria-hidden="true">{{ $meta['title'] ?? '' }}</p>
  <div class="page-hero-in">
    @if (!empty($meta['crumbs']))<nav class="crumbs" aria-label="Fir de navigare"><ol><li><a href="/">Acasă</a></li>@foreach ($meta['crumbs'] as [$name, $path])<li>@if ($loop->last)<span aria-current="page">{{ $name }}</span>@else<a href="{{ $path }}">{{ $name }}</a>@endif</li>@endforeach</ol></nav>@endif
    @yield('pagehero')
  </div>
  <svg class="drip drip-up drip-bg" viewBox="0 0 1440 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1440V18C1410 18 1404 62 1380 62S1352 18 1322 18S1296 40 1270 40S1240 18 1205 18S1182 84 1154 84S1128 18 1096 18S1060 30 1030 30S1004 18 968 18S944 70 918 70S892 18 860 18S820 26 790 26S762 18 726 18S700 92 672 92S646 18 612 18S580 36 548 36S520 18 484 18S460 58 434 58S408 18 372 18S340 28 306 28S280 18 244 18S220 76 194 76S168 18 130 18S96 34 64 34S30 18 0 18Z"/></svg>
</header>
@elseif (!empty($meta['crumbs']))
<nav class="crumbs" aria-label="Fir de navigare"><ol><li><a href="/">Acasă</a></li>@foreach ($meta['crumbs'] as [$name, $path])<li>@if ($loop->last)<span aria-current="page">{{ $name }}</span>@else<a href="{{ $path }}">{{ $name }}</a>@endif</li>@endforeach</ol></nav>
@endif
@yield('content')
</main>
<footer class="site-footer">
  <svg class="drip drip-foot drip-bg" viewBox="0 0 1440 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1440V18C1410 18 1404 62 1380 62S1352 18 1322 18S1296 40 1270 40S1240 18 1205 18S1182 84 1154 84S1128 18 1096 18S1060 30 1030 30S1004 18 968 18S944 70 918 70S892 18 860 18S820 26 790 26S762 18 726 18S700 92 672 92S646 18 612 18S580 36 548 36S520 18 484 18S460 58 434 58S408 18 372 18S340 28 306 28S280 18 244 18S220 76 194 76S168 18 130 18S96 34 64 34S30 18 0 18Z"/></svg>
  <div class="footer-grid">
    <div><h2>Ore de funcționare</h2>
      @if ($org['hours_text'])<p>{{ $org['hours_text'] }}</p>@else<p>Programul diferă de la un punct la altul. <a href="/locatii">Vezi programul fiecărei gelaterii</a>.</p>@endif</div>
    <div><h2>Date de contact</h2>
      <p>{{ $org['legal_name'] }}<br>{{ $org['city'] }}</p>
      @if ($org['email'])<p><a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a></p>@endif
      @if ($org['phone'])<p><a href="tel:{{ preg_replace('/[^+\d]/', '', $org['phone']) }}" data-track="apel">{{ $org['phone'] }}</a></p>@endif
      @if ($org['review_url'])<p><a href="{{ $org['review_url'] }}" rel="noopener">Lasă-ne o recenzie</a></p>@endif</div>
    <nav aria-label="Locații"><h2>Locații</h2>
      <ul>@foreach ($footerLocations ?? [] as $fl)<li><a href="/locatii/{{ $fl->slug }}">{{ $fl->name }}</a></li>@endforeach
      <li><a href="/locatii">Toate locațiile</a></li></ul></nav>
    <div><h2>Urmărește-ne</h2><ul>
      @foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok'] as $k => $label)@if ($org[$k])<li><a href="{{ $org[$k] }}" rel="noopener me">{{ $label }}</a></li>@endif @endforeach
      <li><a href="/politica-de-confidentialitate">Politica de confidențialitate</a></li><li><a href="/politica-cookie">Politica de cookie-uri</a></li>
      @if ($analytics['ga4_id'])<li><button type="button" class="linklike" data-consent-open>Preferințe cookie</button></li>@endif
    </ul></div>
  </div>
  <p class="copyright">{{ $org['name'] }} {{ date('Y') }}@if ($org['credit']) · Realizat de @if ($org['credit_url'])<a href="{{ $org['credit_url'] }}" rel="noopener">{{ $org['credit'] }}</a>@else{{ $org['credit'] }}@endif @endif</p>
</footer>
<a class="route-fab" href="/locatii" data-track="traseu_mobil">Traseu spre gelaterie</a>
@if ($analytics['ga4_id'])
<div class="consent" hidden role="dialog" aria-label="Cookie-uri pentru statistici"><p>Folosim statistici anonime (Google Analytics) doar cu acordul dumneavoastră. <a href="/politica-cookie">Detalii</a></p>
<button type="button" class="btn" data-consent="nu">Refuz</button><button type="button" class="btn btn-primary" data-consent="da">Accept</button></div>
@endif
</body>
</html>
