@extends('admin.layout')
@section('title', 'Cereri')
@section('actions')@if (auth()->user()->allows('cereri.exporta'))<a class="btn" href="{{ route('admin.inquiries.export', request()->query()) }}">Export CSV (filtrat)</a>@endif @endsection
@section('content')
<form class="filters" method="get">
  <label>Caută <input type="search" name="q" value="{{ request('q') }}" placeholder="referință, nume, e-mail…"></label>
  <label>Stare <select name="status"><option value="">Toate</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></label>
  <label>Tip <select name="type"><option value="">Toate</option><option value="contact" @selected(request('type') === 'contact')>Contact</option><option value="eveniment" @selected(request('type') === 'eveniment')>Eveniment</option></select></label>
  <label>Responsabil <select name="assigned"><option value="">Oricine</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('assigned') == $u->id)>{{ $u->name }}</option>@endforeach</select></label>
  <label>De la <input type="date" name="from" value="{{ request('from') }}"></label><label>Până la <input type="date" name="to" value="{{ request('to') }}"></label>
  <button class="btn">Filtrează</button>
</form>
@if ($inquiries->isEmpty())<p class="empty">Nicio cerere pentru filtrele alese. Cererile trimise prin formularele Contact și Evenimente apar aici imediat, chiar dacă e-mailul de notificare nu poate fi trimis.</p>@else
<div class="table-wrap"><table><thead><tr><th>Referință</th><th>Primită</th><th>Tip</th><th>Nume</th><th>Eveniment</th><th>Stare</th><th>Responsabil</th><th>Termen</th></tr></thead><tbody>
@foreach ($inquiries as $i)<tr><td><a href="{{ route('admin.inquiries.show', $i) }}">{{ $i->reference }}</a></td><td>{{ $i->created_at->format('d.m.Y H:i') }}</td><td>{{ $i->type }}</td><td>{{ $i->name }}</td>
<td>{{ $i->event_date ? $i->event_date->format('d.m.Y').' · '.$i->event_city : '—' }}</td>
<td><span class="badge {{ ['nou' => 'info', 'confirmat' => 'ok', 'finalizat' => 'ok', 'pierdut' => 'bad'][$i->status] ?? 'warn' }}">{{ $statuses[$i->status] }}</span>@if ($i->notification_status === 'esuat') <span class="badge bad" title="{{ $i->notification_error }}">e-mail eșuat</span>@endif</td>
<td>{{ $i->assignee?->name ?? '—' }}</td><td>@if ($i->due_on){{ $i->due_on->format('d.m.Y') }}@if ($i->due_on->isPast() && !in_array($i->status, ['finalizat', 'pierdut'])) <span class="badge bad">depășit</span>@endif @else — @endif</td></tr>@endforeach
</tbody></table></div>{{ $inquiries->links('admin.partials.pagination') }}@endif
@endsection
