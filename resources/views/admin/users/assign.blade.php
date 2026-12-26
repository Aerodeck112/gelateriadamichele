<tr><td><select name="assignments[{{ $n }}][role_id]" aria-label="Rol" required>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected(($a['role_id'] ?? '') == $r->id)>{{ $r->name }}</option>@endforeach</select></td>
<td><select name="assignments[{{ $n }}][location_id]" aria-label="Locație"><option value="">Toate locațiile</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(($a['location_id'] ?? '') == $l->id)>{{ $l->name }}</option>@endforeach</select></td>
<td><button type="button" class="btn link danger" data-remove-row>Elimină</button></td></tr>
