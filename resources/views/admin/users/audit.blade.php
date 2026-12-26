@extends('admin.layout')
@section('title', 'Istoric modificări')
@section('content')
<form class="filters" method="get">
  <label>Utilizator <select name="user"><option value="">Toți</option>@foreach ($users as $id => $n)<option value="{{ $id }}" @selected(request('user') == $id)>{{ $n }}</option>@endforeach</select></label>
  <label>Acțiune (începe cu) <input name="action" value="{{ request('action') }}" placeholder="ex. document"></label>
  <label>De la <input type="date" name="from" value="{{ request('from') }}"></label><label>Până la <input type="date" name="to" value="{{ request('to') }}"></label><button class="btn">Filtrează</button>
</form>
@if ($logs->isEmpty())<p class="empty">Nicio înregistrare pentru filtrele alese.</p>@else
<div class="table-wrap"><table><thead><tr><th>Moment</th><th>Autor</th><th>Acțiune</th><th>Obiect</th><th>Detalii</th></tr></thead><tbody>
@foreach ($logs as $l)<tr><td>{{ $l->created_at->format('d.m.Y H:i:s') }}</td><td>{{ $users[$l->user_id] ?? 'sistem' }}</td><td>{{ $l->action }}</td><td>{{ $l->subject_type }}{{ $l->subject_id ? ' #'.$l->subject_id : '' }}</td>
<td><code style="font-size:.8rem;word-break:break-word">{{ $l->changes ? \Illuminate\Support\Str::limit(json_encode($l->changes, JSON_UNESCAPED_UNICODE), 300) : '' }}</code></td></tr>@endforeach
</tbody></table></div>{{ $logs->links('admin.partials.pagination') }}@endif
@endsection
