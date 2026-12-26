@extends('admin.layout')
@section('title', 'Program — '.$location->name)
@section('content')
@php $days = [1 => 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă', 'Duminică']; $can = auth()->user()->allows('locatii.editeaza', $location->id); @endphp
<p class="mode-banner">Pe site se afișează acum: <strong>{{ $status['label'] }}</strong>.
@unless ($location->schedule_confirmed) Programul nu este marcat ca fiind confirmat, deci vizitatorii văd „Verifică programul”. Confirmarea se face din fișa locației.@endunless</p>
<form method="post" action="{{ route('admin.locations.hours.save', $location) }}" class="form">@csrf
  <h2>Program săptămânal</h2>
  <table><thead><tr><th>Zi</th><th>Deschide</th><th>Închide</th><th>Închis</th></tr></thead><tbody>
  @foreach ($days as $n => $label)@php $h = $location->hours->firstWhere('weekday', $n); @endphp
  <tr><th scope="row">{{ $label }}</th><td><input type="time" name="hours[{{ $n }}][opens]" value="{{ $h?->opens ? substr($h->opens, 0, 5) : '' }}" aria-label="{{ $label }} deschide" @disabled(!$can)></td>
  <td><input type="time" name="hours[{{ $n }}][closes]" value="{{ $h?->closes ? substr($h->closes, 0, 5) : '' }}" aria-label="{{ $label }} închide" @disabled(!$can)></td>
  <td><input type="checkbox" name="hours[{{ $n }}][closed]" value="1" aria-label="{{ $label }} închis" @checked($h?->closed) @disabled(!$can)></td></tr>@endforeach
  </tbody></table>
  <h2>Excepție nouă (închidere specială sau program de sărbători)</h2>
  <div class="filters"><label>Data <input type="date" name="exception[date]"></label><label>Deschide <input type="time" name="exception[opens]"></label><label>Închide <input type="time" name="exception[closes]"></label><label>Notă publică <input name="exception[note]" maxlength="255" placeholder="ex. Închis de Paște"></label></div>
  <p class="hint">Fără ore = închis toată ziua. Excepțiile au prioritate față de programul săptămânal.</p>
  @if ($can)<button class="btn primary">Salvează</button>@endif
</form>
<h2>Excepții</h2>
@if ($location->exceptions->isEmpty())<p class="empty">Nicio excepție.</p>@else
<div class="table-wrap"><table><thead><tr><th>Data</th><th>Program</th><th>Notă</th><th></th></tr></thead><tbody>
@foreach ($location->exceptions->sortBy('date') as $e)<tr><td>{{ $e->date->format('d.m.Y') }}</td><td>{{ $e->closed ? 'Închis' : substr($e->opens, 0, 5).'–'.substr($e->closes, 0, 5) }}</td><td>{{ $e->note }}</td>
<td>@if ($can)<form method="post" action="{{ route('admin.locations.hours.save', $location) }}">@csrf<input type="hidden" name="remove_exception" value="{{ $e->id }}"><button class="btn link danger">Șterge</button></form>@endif</td></tr>@endforeach
</tbody></table></div>@endif
@endsection
