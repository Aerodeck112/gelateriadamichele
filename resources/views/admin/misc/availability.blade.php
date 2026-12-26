@extends('admin.layout')
@section('title', 'Ce găsești azi')
@section('content')
@if (!$location)<p class="empty">Nu aveți acces la nicio locație.</p>@else
<form class="filters" method="get"><label>Locație <select name="location" onchange="this.form.submit()">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($l->id === $location->id)>{{ $l->name }}</option>@endforeach</select></label><noscript><button class="btn">Alege</button></noscript></form>
<p class="mode-banner">@if ($current['fresh'])Publicat azi la {{ $current['updated_at']->format('H:i') }}. Lista expiră automat la miezul nopții.@else Nimic publicat azi pentru {{ $location->name }}: site-ul afișează catalogul general, fără promisiuni de stoc.@endif</p>
@if ($flavors->isEmpty())<p class="empty">Nu există arome publicate. Adăugați și publicați arome în secțiunea Arome.</p>@else
<form method="post" action="{{ route('admin.availability.save', $location) }}" class="form">@csrf
  @php $on = $current['fresh'] ? $current['flavors']->pluck('id')->all() : []; @endphp
  @foreach ($flavors as $f)<label class="check" style="margin-bottom:8px"><input type="checkbox" name="flavors[]" value="{{ $f->id }}" @checked(in_array($f->id, $on))> {{ $f->name }}</label>@endforeach
  @if (auth()->user()->allows('disponibilitate.editeaza', $location->id))<div class="form-actions"><button class="btn primary">Publică pentru azi</button></div>@endif
</form>@endif
@endif
@endsection
