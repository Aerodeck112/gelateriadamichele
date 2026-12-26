@if ($doc->status === 'ciorna')<span class="badge warn">Ciornă</span>
@elseif ($doc->status === 'stornat')<span class="badge bad">Stornat</span>
@elseif ($doc->type === 'transfer' && $doc->transfer_state === 'expediat')<span class="badge info">Expediat · în tranzit</span>
@elseif ($doc->type === 'transfer')<span class="badge ok">Recepționat</span>
@else<span class="badge ok">Confirmat</span>@endif
