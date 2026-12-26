@extends('admin.layout')
@section('title', 'Import '.($kind === 'z' ? 'rapoarte Z' : 'vânzări').' — '.$register->serial)
@section('content')
<p>Fișier: <strong>{{ $name }}</strong></p>
<form method="post" action="{{ route('admin.sales.step') }}" class="form wide">@csrf
  <input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="cash_register_id" value="{{ $register->id }}"><input type="hidden" name="delimiter" value="{{ $delimiter }}">
  <h2>Maparea coloanelor</h2>
  <div class="filters">@foreach ($fields as $f)<label>{{ $labels[$f] }} <select name="map[{{ $f }}]"><option value="">—</option>@foreach ($header as $h)<option value="{{ $h }}" @selected(($map[$f] ?? '') === $h)>{{ $h }}</option>@endforeach</select></label>@endforeach</div>
  <div class="form-actions"><button class="btn">Previzualizează</button>
  @if ($preview && !$preview['errors'] && $preview['rows'])<button class="btn primary" name="confirm" value="1">Confirmă importul ({{ $preview['new'] }} noi)</button>@endif
  <a class="btn" href="{{ route('admin.sales.index') }}">Renunță</a></div>
</form>
@if ($preview)
  @if ($preview['errors'])<div class="flash err"><p><strong>Importul nu poate fi confirmat până la corectarea erorilor:</strong></p>@foreach (array_slice($preview['errors'], 0, 30) as $e)<p>{{ $e }}</p>@endforeach</div>@endif
  <p>Rânduri valide: {{ count($preview['rows']) }} · noi: <strong>{{ $preview['new'] }}</strong> · deja importate (vor fi sărite): <strong>{{ $preview['duplicate'] }}</strong></p>
  @if ($preview['rows'])<div class="table-wrap"><table><thead><tr>@foreach ($fields as $f)<th>{{ $labels[$f] }}</th>@endforeach<th>Stare</th></tr></thead><tbody>
  @foreach (array_slice($preview['rows'], 0, 100) as $r)<tr>@foreach ($fields as $f)<td>{{ $r[$f] }}</td>@endforeach<td>@if ($r['duplicate'])<span class="badge warn">Există deja</span>@else<span class="badge ok">Nou</span>@endif</td></tr>@endforeach
  </tbody></table></div>@endif
@endif
@endsection
