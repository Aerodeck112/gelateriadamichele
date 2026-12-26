<!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title') · Panou {{ config('app.name') }}</title>
<link rel="stylesheet" href="{{ asset('admin.css') }}?v={{ config('app.asset_version', '1') }}">
</head>
<body>
<a class="skip" href="#main">Sari la conținut</a>
<header class="topbar">
  <button class="nav-toggle" aria-controls="nav" aria-expanded="false">Meniu</button>
  <a class="brand" href="{{ route('admin.dashboard') }}">{{ config('app.name') }}</a>
  <span class="who">{{ auth()->user()->name }}</span>
  <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="btn link">Ieșire</button></form>
</header>
<div class="shell">
<nav id="nav" class="nav" aria-label="Meniu panou">
  @foreach (\App\Admin\Menu::items() as $group => $items)
    @php $visible = array_filter($items, fn ($i) => auth()->user()->allows($i[3])); @endphp
    @if ($visible)
      @if ($group)<p class="nav-group">{{ $group }}</p>@endif
      <ul>
      @foreach ($visible as [$label, $route, $params])
        @continue(! Route::has($route))
        @php $url = route($route, $params); @endphp
        <li><a href="{{ $url }}" @if (str_starts_with(url()->current(), $url) && ($route !== 'admin.dashboard' || url()->current() === $url)) aria-current="page" @endif>{{ $label }}</a></li>
      @endforeach
      </ul>
    @endif
  @endforeach
</nav>
<main id="main" class="main">
  <div class="page-head"><h1>@yield('title')</h1><div class="page-actions">@yield('actions')</div></div>
  @if (session('status'))<p class="flash ok" role="status">{{ session('status') }}</p>@endif
  @if ($errors->any())<div class="flash err" role="alert">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
  @yield('content')
</main>
</div>
<script src="{{ asset('admin.js') }}?v={{ config('app.asset_version', '1') }}" defer></script>
</body>
</html>
