<!doctype html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title') · Panou {{ config('app.name') }}</title>
<link rel="stylesheet" href="{{ asset('admin.css') }}?v={{ config('app.asset_version', '1') }}">
</head>
<body class="auth">
<main class="auth-card">
  <p class="auth-brand">{{ config('app.name') }}</p>
  <h1>@yield('title')</h1>
  @if (session('status'))<p class="flash ok" role="status">{{ session('status') }}</p>@endif
  @if ($errors->any())<div class="flash err" role="alert">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
  @yield('content')
</main>
</body>
</html>
