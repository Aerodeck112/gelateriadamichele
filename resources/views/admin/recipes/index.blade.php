@extends('admin.layout')
@section('title', 'Rețetar')
@section('content')
<p class="mode-banner">Rețetele, gramajele și costurile sunt interne și nu se publică pe site.</p>
@if ($recipes->isEmpty())<p class="empty">Nicio rețetă. Definiți întâi produsul în Articole (tip „produs finit” sau „semifabricat”), apoi adăugați rețeta mai jos.</p>
@else
<div class="table-wrap"><table><thead><tr><th>Rețetă</th><th>Produs</th><th>Versiune activă</th><th>Versiuni</th></tr></thead><tbody>
@foreach ($recipes as $r)<tr><td><a href="{{ route('admin.recipes.show', $r) }}">{{ $r->name }}</a></td><td>{{ $r->item->name }}</td>
<td>{{ $r->versions->firstWhere('status', 'activa')?->version ? 'v'.$r->versions->firstWhere('status', 'activa')->version : '— nicio versiune activă —' }}</td><td>{{ $r->versions->count() }}</td></tr>@endforeach
</tbody></table></div>@endif
@if (auth()->user()->allows('retete.editeaza'))
<form method="post" action="{{ route('admin.recipes.store') }}" class="form" style="margin-top:16px">@csrf
  <h2>Rețetă nouă</h2>
  <div class="field"><label for="rn">Denumire</label><input id="rn" name="name" required></div>
  <div class="field"><label for="ri">Produs rezultat</label><select id="ri" name="item_id" required>@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select></div>
  <button class="btn primary">Creează</button>
</form>@endif
@endsection
