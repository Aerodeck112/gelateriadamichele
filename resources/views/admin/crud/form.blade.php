@extends('admin.layout')
@section('title', ($row->exists ? 'Editare ' : 'Adăugare ').$def['singular'])
@section('content')
<form method="post" class="form" action="{{ $row->exists ? route('admin.crud.update', [$def['key'], $row->getKey()]) : route('admin.crud.store', $def['key']) }}">
  @csrf @if ($row->exists) @method('put') @endif
  @foreach ($def['fields'] as $name => $f)
    @php
      $id = 'f_'.str_replace('.', '_', $name);
      $html = str_contains($name, '.') ? preg_replace('/\.(\w+)/', '[$1]', $name) : $name;
      $value = old($name, data_get($row, $name));
      if (is_array($value)) $value = implode(', ', $value);
      if ($value instanceof \DateTimeInterface) $value = $value->format('Y-m-d');
      $required = str_contains($f[2], 'required');
    @endphp
    <div class="field @error($name) has-error @enderror">
      @if ($f[1] === 'checkbox')
        <label class="check"><input type="hidden" name="{{ $html }}" value="0"><input id="{{ $id }}" type="checkbox" name="{{ $html }}" value="1" @checked($value)> {{ $f[0] }}</label>
      @else
        <label for="{{ $id }}">{{ $f[0] }} @if ($required)<span aria-hidden="true">*</span>@endif</label>
        @if ($f[1] === 'select')
          <select id="{{ $id }}" name="{{ $html }}" @required($required)>
            @if (isset($f['empty']) || !$required)<option value="">{{ $f['empty'] ?? '—' }}</option>@endif
            @foreach ($options[$name] ?? [] as $k => $label)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $label }}</option>@endforeach
          </select>
        @elseif ($f[1] === 'textarea')
          <textarea id="{{ $id }}" name="{{ $html }}" rows="4">{{ $value }}</textarea>
        @else
          <input id="{{ $id }}" name="{{ $html }}" value="{{ $value }}" @required($required)
            type="{{ ['decimal' => 'text', 'tags' => 'text'][$f[1]] ?? $f[1] }}" @if ($f[1] === 'decimal') inputmode="decimal" @endif>
        @endif
      @endif
      @isset($f['hint'])<p class="hint">{{ $f['hint'] }}</p>@endisset
      @error($name)<p class="error">{{ $message }}</p>@enderror
    </div>
  @endforeach
  <div class="form-actions"><button class="btn primary">Salvează</button> <a class="btn" href="{{ route('admin.crud.index', $def['key']) }}">Renunță</a></div>
</form>
@endsection
