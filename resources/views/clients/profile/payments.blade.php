{{-- Payments tab of the client profile. Needs $client, $billing. Re-rendered by GET clients/{id}/billing. --}}
@php
    $cur = $billing['currency'];
    $money = function ($n) use ($cur) { return $cur . number_format((float) $n, 2); };
    $payments = $billing['payments'];
    $methodClass = [
        'cash' => 'm-cash', 'bkash' => 'm-bkash', 'nagad' => 'm-nagad', 'bank' => 'm-bank',
        'other' => 'm-other', 'advance' => 'm-wallet', 'deposit' => 'm-wallet',
    ];
@endphp

<div class="cp-pane-head">
    <div class="cp-pane-stats">
        <span><small>Paid this year</small><b>{{ $money($billing['paid_this_year']) }}</b></span>
        <span><small>All time</small><b>{{ $money($billing['total_paid']) }}</b></span>
        <span><small>Payments</small><b>{{ $billing['payments_total_count'] }}</b></span>
    </div>
    <div class="cp-pane-actions">
        <a href="{{ route('clients.payments-statement-pdf', $client->id) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm">
            <i class="fas fa-file-pdf"></i> Statement
        </a>
        @if($billing['collect_bill_id'])
            <button type="button" class="btn btn-success btn-sm" data-collect="{{ $billing['collect_bill_id'] }}">
                <i class="fas fa-hand-holding-usd"></i> Collect
            </button>
        @endif
    </div>
</div>

@if($payments->isEmpty())
    <div class="cp-empty">
        <i class="fas fa-receipt"></i>
        <p>No payments received from this client yet.</p>
    </div>
@else
    <div class="cp-table-wrap">
        <table class="cp-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>For</th>
                    <th class="text-end">Amount</th>
                    <th>Method</th>
                    <th>Reference / note</th>
                    <th class="text-end">Receipt</th>
                </tr>
            </thead>
            <tbody>
                @foreach($payments as $payment)
                    <tr>
                        <td data-label="Date">
                            {{ optional($payment->payment_date)->format('d M Y') }}
                            @if($payment->created_at)
                                <small class="d-block text-muted">{{ $payment->created_at->format('h:i A') }}</small>
                            @endif
                        </td>
                        <td data-label="For">
                            @if($payment->dueBill)
                                <a href="{{ route('due-bills.show', $payment->dueBill->id) }}">{{ $payment->dueBill->month_year }}</a>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td data-label="Amount" class="text-end cp-num fw-bold text-success">{{ $money($payment->amount) }}</td>
                        <td data-label="Method">
                            <span class="cp-method {{ $methodClass[$payment->payment_method] ?? 'm-other' }}">{{ $payment->method_label }}</span>
                        </td>
                        <td data-label="Reference" class="cp-note-cell">
                            @if($payment->transaction_id)
                                <span class="cp-mono">{{ $payment->transaction_id }}</span>
                            @endif
                            @if($payment->notes)
                                <small class="d-block text-muted">{{ \Illuminate\Support\Str::limit($payment->notes, 80) }}</small>
                            @endif
                            @if(!$payment->transaction_id && !$payment->notes)
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-end cp-row-actions">
                            <a href="{{ route('due-bill-payments.invoice', $payment->id) }}" target="_blank" rel="noopener" class="cp-icon-btn" title="Payment receipt" aria-label="Receipt">
                                <i class="fas fa-print"></i>
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($billing['payments_total_count'] > $payments->count())
        <div class="text-center mt-3">
            <a href="{{ route('clients.payment-history', $client->id) }}" class="btn btn-light btn-sm">
                Showing the latest {{ $payments->count() }} of {{ $billing['payments_total_count'] }} — see full history
            </a>
        </div>
    @endif
@endif
