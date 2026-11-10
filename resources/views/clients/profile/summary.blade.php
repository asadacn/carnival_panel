{{-- Money at a glance on the client profile. Needs $client, $billing. Re-rendered by GET clients/{id}/billing. --}}
@php
    $cur = $billing['currency'];
    $money = function ($n) use ($cur) { return $cur . number_format((float) $n, 2); };
    $oldest = $billing['oldest_open'];
    $last = $billing['last_payment'];
    $current = $billing['current_bill'];
@endphp
<div class="cp-tiles">
    <button type="button" class="cp-tile {{ $billing['total_due'] > 0 ? 'is-due' : 'is-clear' }}" data-go-tab="billing">
        <span class="cp-tile-ico"><i class="fas {{ $billing['total_due'] > 0 ? 'fa-file-invoice-dollar' : 'fa-check-circle' }}"></i></span>
        <span class="cp-tile-body">
            <span class="cp-tile-label">Total due</span>
            <span class="cp-tile-value">{{ $billing['total_due'] > 0 ? $money($billing['total_due']) : 'No due' }}</span>
            <span class="cp-tile-hint">
                @if($billing['open_count'] > 0)
                    {{ $billing['open_count'] }} unpaid {{ \Illuminate\Support\Str::plural('bill', $billing['open_count']) }}
                    @if($oldest) · since {{ $oldest->month_year }} @endif
                    @if($billing['overdue_count'] > 0)
                        · <b class="text-danger">{{ $billing['overdue_count'] }} overdue</b>
                    @endif
                @else
                    All bills are paid
                @endif
            </span>
        </span>
    </button>

    <button type="button" class="cp-tile is-month" data-go-tab="billing">
        <span class="cp-tile-ico"><i class="fas fa-calendar-alt"></i></span>
        <span class="cp-tile-body">
            <span class="cp-tile-label">{{ $billing['current_period_label'] }}</span>
            <span class="cp-tile-value">
                @if($current)
                    @if($current->display_status === 'paid')
                        <span class="text-success">Paid</span>
                    @else
                        {{ $money($current->remaining) }} <small>due</small>
                    @endif
                @else
                    <span class="text-muted">Not billed</span>
                @endif
            </span>
            <span class="cp-tile-hint">
                @if($billing['package_price'] !== null)
                    {{ $client->package }} · {{ $money($billing['package_price']) }}/month
                @else
                    {{ $client->package ?: 'No package' }}
                @endif
            </span>
        </span>
    </button>

    <button type="button" class="cp-tile is-paid" data-go-tab="payments">
        <span class="cp-tile-ico"><i class="fas fa-receipt"></i></span>
        <span class="cp-tile-body">
            <span class="cp-tile-label">Last payment</span>
            <span class="cp-tile-value">{{ $last ? $money($last->amount) : '—' }}</span>
            <span class="cp-tile-hint">
                @if($last)
                    {{ optional($last->payment_date)->format('d M Y') }} · {{ $last->method_label }}
                    @if($last->payment_date)
                        @php($ago = $last->payment_date->copy()->startOfDay()->diffInDays(now()->startOfDay(), false))
                        ({{ $ago <= 0 ? 'today' : ($ago === 1 ? 'yesterday' : $ago . ' days ago') }})
                    @endif
                @else
                    No payment yet
                @endif
            </span>
        </span>
    </button>

    @if($billing['wallet_ready'])
        <button type="button" class="cp-tile is-wallet" data-go-tab="wallet">
            <span class="cp-tile-ico"><i class="fas fa-piggy-bank"></i></span>
            <span class="cp-tile-body">
                <span class="cp-tile-label">Advance · Deposit</span>
                <span class="cp-tile-value">{{ $money($billing['advance']) }}</span>
                <span class="cp-tile-hint">Deposit {{ $money($billing['deposit']) }}</span>
            </span>
        </button>
    @else
        <button type="button" class="cp-tile is-wallet" data-go-tab="payments">
            <span class="cp-tile-ico"><i class="fas fa-coins"></i></span>
            <span class="cp-tile-body">
                <span class="cp-tile-label">Paid this year</span>
                <span class="cp-tile-value">{{ $money($billing['paid_this_year']) }}</span>
                <span class="cp-tile-hint">All time {{ $money($billing['total_paid']) }}</span>
            </span>
        </button>
    @endif
</div>
