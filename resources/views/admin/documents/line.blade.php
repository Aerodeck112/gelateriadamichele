<tr>
@if ($type === 'receptie')
  <td><select name="lines[{{ $i }}][item_id]" required aria-label="Articol"><option value="">—</option>@foreach ($items as $it)<option value="{{ $it->id }}" @selected(($l['item_id'] ?? '') == $it->id)>{{ $it->name }}</option>@endforeach</select></td>
  <td><input name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? '' }}" inputmode="decimal" required size="8" aria-label="Cantitate"></td>
  <td><select name="lines[{{ $i }}][unit_id]" required aria-label="Unitate">@foreach ($units as $u)<option value="{{ $u->id }}" @selected(($l['unit_id'] ?? '') == $u->id)>{{ $u->code }}</option>@endforeach</select></td>
  <td><input name="lines[{{ $i }}][unit_cost]" value="{{ $l['unit_cost'] ?? '' }}" inputmode="decimal" required size="8" aria-label="Cost unitar"></td>
  <td><input name="lines[{{ $i }}][lot_code]" value="{{ $l['lot_code'] ?? '' }}" required size="12" aria-label="Cod lot"></td>
  <td><input type="date" name="lines[{{ $i }}][expires_on]" value="{{ $l['expires_on'] ?? '' }}" aria-label="Expiră la"></td>
@else
  <td><select name="lines[{{ $i }}][lot_id]" required aria-label="Lot"><option value="">—</option>
    @foreach ($stock as $s)<option value="{{ $s->lot_id }}" @selected(($l['lot_id'] ?? '') == $s->lot_id)>{{ $s->item_name }} · lot {{ $s->lot_code }} · {{ $s->wh_code }} · {{ rtrim(rtrim($s->quantity, '0'), '.') }}@if ($s->expires_on) · exp. {{ \Illuminate\Support\Carbon::parse($s->expires_on)->format('d.m.Y') }}@endif</option>@endforeach
  </select></td>
  <td><input name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? '' }}" inputmode="decimal" required size="8" aria-label="Cantitate"></td>
@endif
  <td><button type="button" class="btn link danger" data-remove-row>Elimină</button></td>
</tr>
