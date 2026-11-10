{{-- Billing tab of the client profile: every bill with its actions. Needs $client, $billing. Re-rendered by GET clients/{id}/billing. --}}
@php
    $cur = $billing['currency'];
    $money = function ($n) use ($cur) { return $cur . number_format((float) $n, 2); };
    $bills = $billing['bills'];
    $openCount = $billing['open_count'];
    $paidCount = $bills->where('display_status', 'paid')->count();
    $statusMeta = [
        'paid'    => ['Paid', 'st-paid', 'fa-check-circle'],
        'partial' => ['Partly paid', 'st-partial', 'fa-adjust'],
        'unpaid'  => ['Unpaid', 'st-unpaid', 'fa-clock'],
        'overdue' => ['Overdue', 'st-overdue', 'fa-exclamation-circle'],
    ];
    $today = now()->startOfDay();
@endphp

<div class="cp-pane-head">
    <div class="cp-filter" role="group" aria-label="Filter bills">
        <button type="button" class="cp-chip-btn is-on" data-bill-filter="all">All <span>{{ $bills->count() }}</span></button>
        <button type="button" class="cp-chip-btn" data-bill-filter="open">Unpaid <span>{{ $openCount }}</span></button>
        <button type="button" class="cp-chip-btn" data-bill-filter="paid">Paid <span>{{ $paidCount }}</span></button>
    </div>
    <div class="cp-pane-actions">
        <a href="{{ route('clients.bills-statement-pdf', $client->id) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm">
            <i class="fas fa-file-pdf"></i> Statement
        </a>
        <button type="button" class="btn btn-primary btn-sm" data-action="new-bill">
            <i class="fas fa-plus"></i> New bill
        </button>
    </div>
</div>

@if(!$billing['current_bill'] && !$client->closed_at)
    <div class="cp-notice">
        <i class="fas fa-info-circle"></i>
        <div>No bill for <b>{{ $billing['current_period_label'] }}</b> yet.</div>
        <button type="button" class="btn btn-sm btn-outline-primary ms-auto" data-action="new-bill">
            Create {{ now()->format('M') }} bill
            @if($billing['package_price'] !== null) ({{ $money($billing['package_price']) }}) @endif
        </button>
    </div>
@endif

@if($bills->isEmpty())
    <div class="cp-empty">
        <i class="fas fa-file-invoice"></i>
        <p>No bills for this client yet.</p>
    </div>
@else
    <div class="cp-table-wrap">
        <table class="cp-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th>Due date</th>
                    <th class="text-end">Bill</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Due</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($bills as $bill)
                    @php
                        [$label, $cls, $icon] = $statusMeta[$bill->display_status];
                        $late = $bill->display_status === 'overdue' && $bill->due_date
                            ? $bill->due_date->copy()->startOfDay()->diffInDays($today) : 0;
                    @endphp
                    <tr data-bill-row="{{ $bill->display_status === 'paid' ? 'paid' : 'open' }}" class="{{ $bill->display_status === 'overdue' ? 'is-overdue' : '' }}">
                        <td data-label="Month">
                            <a href="{{ route('due-bills.show', $bill->id) }}" class="cp-bill-period">{{ $bill->month_year }}</a>
                            <small class="d-block text-muted">Billed {{ optional($bill->bill_date)->format('d M Y') }}</small>
                        </td>
                        <td data-label="Due date">
                            {{ optional($bill->due_date)->format('d M Y') ?: '—' }}
                            @if($late > 0)
                                <small class="d-block text-danger fw-semibold">{{ $late }} {{ \Illuminate\Support\Str::plural('day', $late) }} late</small>
                            @endif
                        </td>
                        <td data-label="Bill" class="text-end cp-num">{{ $money($bill->amount) }}</td>
                        <td data-label="Paid" class="text-end cp-num">{{ (float) $bill->paid_amount > 0 ? $money($bill->paid_amount) : '—' }}</td>
                        <td data-label="Due" class="text-end cp-num {{ $bill->remaining > 0 ? 'text-danger fw-bold' : 'text-muted' }}">
                            {{ $bill->remaining > 0 ? $money($bill->remaining) : '—' }}
                        </td>
                        <td data-label="Status"><span class="cp-status {{ $cls }}"><i class="fas {{ $icon }}"></i> {{ $label }}</span></td>
                        <td class="text-end cp-row-actions">
                            @if($bill->remaining > 0)
                                <button type="button" class="btn btn-success btn-xs" data-collect="{{ $bill->id }}">
                                    <i class="fas fa-hand-holding-usd"></i> Collect
                                </button>
                                <button type="button" class="cp-icon-btn" data-remind="{{ $bill->id }}" title="Send payment reminder SMS" aria-label="Send reminder for {{ $bill->month_year }}">
                                    <i class="fas fa-bell"></i>
                                </button>
                            @endif
                            <a href="{{ route('due-bills.invoice', $bill->id) }}" target="_blank" rel="noopener" class="cp-icon-btn" title="Invoice" aria-label="Invoice for {{ $bill->month_year }}">
                                <i class="fas fa-print"></i>
                            </a>
                            <a href="{{ route('due-bills.edit', $bill->id) }}" class="cp-icon-btn" title="Edit bill" aria-label="Edit bill {{ $bill->month_year }}">
                                <i class="fas fa-pen"></i>
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="fw-bold">Total</td>
                    <td class="text-end cp-num fw-bold">{{ $money($bills->sum('amount')) }}</td>
                    <td class="text-end cp-num fw-bold">{{ $money($bills->sum('paid_amount')) }}</td>
                    <td class="text-end cp-num fw-bold text-danger">{{ $money($billing['total_due']) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
        <div class="cp-empty cp-filter-empty d-none"><i class="fas fa-filter"></i><p>No bills match this filter.</p></div>
    </div>
@endif
