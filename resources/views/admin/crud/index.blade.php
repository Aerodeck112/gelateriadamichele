@extends('admin.layout')
@section('title', $def['title'])
@section('actions')
@if (auth()->user()->allows($def['permission'].'.editeaza'))<a class="btn primary" href="{{ route('admin.crud.create', $def['key']) }}">Adaugă {{ $def['singular'] }}</a>@endif
@endsection
@section('content')
@if (!empty($def['search']))
<form class="filters" method="get"><label class="sr-only" for="q">Caută</label><input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="Caută…"><button class="btn">Caută</button></form>
@endif
@if ($rows->isEmpty())
  <p class="empty">Nu există încă înregistrări. @if (auth()->user()->allows($def['permission'].'.editeaza'))<a href="{{ route('admin.crud.create', $def['key']) }}">Adaugă prima {{ $def['singular'] }}</a>.@endif</p>
@else
<div class="table-wrap"><table>
  <thead><tr>@foreach ($def['columns'] as $label)<th>{{ $label }}</th>@endforeach<th><span class="sr-only">Acțiuni</span></th></tr></thead>
  <tbody>
  @foreach ($rows as $row)
    <tr>
      @foreach ($def['columns'] as $col => $label)
        @php $v = $row->{$col}; @endphp
        <td data-label="{{ $label }}">
          @if (is_bool($v)) {{ $v ? 'Da' : 'Nu' }}
          @elseif ($v instanceof \DateTimeInterface) {{ $v->format('d.m.Y') }}
          @elseif (isset($options[$col])) {{ $options[$col][$v] ?? '—' }}
          @else {{ $v ?? '—' }} @endif
        </td>
      @endforeach
      <td class="row-actions">
        @foreach ($def['links'] ?? [] as [$route, $label])<a href="{{ route($route, $row->getKey()) }}">{{ $label }}</a>@endforeach
        @if (auth()->user()->allows($def['permission'].'.editeaza'))
          <a href="{{ route('admin.crud.edit', [$def['key'], $row->getKey()]) }}">Editează</a>
          @if (empty($def['no_delete']))
          <form method="post" action="{{ route('admin.crud.destroy', [$def['key'], $row->getKey()]) }}" data-confirm="Ștergeți această înregistrare?">@csrf @method('delete')<button class="btn link danger">Șterge</button></form>
          @endif
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table></div>
{{ $rows->links('admin.partials.pagination') }}
@endif
@endsection
