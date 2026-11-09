{{-- One piece of equipment ($kind = 'cable' | 'onu') of a closed client: where it stands, and the one-click next step.
     State comes from ClosedClientsQuery::equipmentState(): returned | own (the client's own, nothing to collect) | pending | overdue.
     The status pill opens the details dialog (date, notes); the button under it is the quick action.
     Buttons carry escaped data-* attributes; clients/partials/closed_scripts.blade.php listens for [data-closed-action]. --}}
@php
    $isCable = $kind === 'cable';
    $label   = $isCable ? 'Cable' : 'ONU';
    $state   = \App\Services\ClosedClientsQuery::equipmentState($client, $kind);
    $at      = $isCable ? $client->cable_returned_at : $client->onu_returned_at;
    $reason  = trim((string) ($isCable ? $client->cable_return_reason : $client->onu_return_reason));
    $days    = \App\Services\ClosedClientsQuery::daysClosed($client);
    $who     = 'data-id="' . e($client->id) . '" data-name="' . e($client->name) . '" data-kind="' . $kind . '"'
             . ' data-state="' . $state . '" data-reason="' . e($reason) . '" data-date="' . ($at ? e($at->format('Y-m-d')) : '') . '"';

    if ($state === 'returned') {
        $pillText = 'Returned' . ($at ? ' · ' . $at->format('d M') : '');
        $pillTip  = ($at ? 'Returned on ' . $at->format('d F Y') . '. ' : '') . ($reason !== '' ? 'Note: ' . $reason . '. ' : '') . 'Click to edit.';
    } elseif ($state === 'own') {
        $pillText = "Client's own";
        $pillTip  = 'This ' . $label . ' belongs to the client: nothing to collect. Click if it came back anyway.';
    } else {
        $pillText = ($state === 'overdue' ? 'Overdue' : 'Pending') . ' · ' . ($days === 0 ? 'today' : $days . 'd');
        $pillTip  = 'Closed ' . ($days === 0 ? 'today' : $days . ' ' . ($days === 1 ? 'day' : 'days') . ' ago') . '. ' . ($reason !== '' ? 'Note: ' . $reason . '. ' : '') . 'Click for date and notes.';
    }
@endphp
<div class="cx-eq cx-eq-{{ $state }}">
    <span class="cx-eq-label">{{ $label }}</span>
    <button type="button" class="cx-pill cx-pill-{{ $state }}" data-closed-action="manage" {!! $who !!} title="{{ $pillTip }}">
        <span class="cx-dot"></span> {{ $pillText }} <i class="fas fa-pen cx-pill-pen"></i>
    </button>
    @if(($state === 'pending' || $state === 'overdue') && $reason !== '')
        <span class="cx-eq-note" title="{{ $reason }}">{{ \Illuminate\Support\Str::limit($reason, 24) }}</span>
    @endif
    @if($state === 'pending' || $state === 'overdue')
        <button type="button" class="cx-btn cx-btn-ok" data-closed-action="quick-return" {!! $who !!} title="Mark the {{ $label }} as returned today"><i class="fas fa-check"></i> Mark returned</button>
    @elseif($state === 'returned')
        <button type="button" class="cx-btn cx-btn-undo" data-closed-action="quick-unreturn" {!! $who !!} title="The {{ $label }} was not returned after all"><i class="fas fa-undo"></i> Undo</button>
    @endif
</div>
