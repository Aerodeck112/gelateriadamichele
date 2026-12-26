@extends('admin.layout')
@section('title', 'Adăugare pagină')
@section('content')
<form method="post" action="{{ route('admin.pages.store') }}" class="form">@csrf
  <div class="field @error('title') has-error @enderror"><label for="title">Titlu <span aria-hidden="true">*</span></label>
    <input id="title" name="title" value="{{ old('title') }}" required maxlength="255">@error('title')<p class="error">{{ $message }}</p>@enderror</div>
  <div class="field @error('path') has-error @enderror"><label for="path">Cale <span aria-hidden="true">*</span></label>
    <input id="path" name="path" value="{{ old('path', '/') }}" required maxlength="255" pattern="/([a-z0-9\-]+(/[a-z0-9\-]+)*)?">
    <p class="hint">Adresa paginii pe site, ex. <code>/despre-noi</code>. Litere mici, cifre și cratime. Pagina se creează ca ciornă și nu apare pe site până la publicare.</p>
    @error('path')<p class="error">{{ $message }}</p>@enderror</div>
  <div class="form-actions"><button class="btn primary">Creează ciorna</button> <a class="btn" href="{{ route('admin.pages.index') }}">Renunță</a></div>
</form>
@endsection
