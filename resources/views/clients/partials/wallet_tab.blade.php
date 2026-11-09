{{-- Ledger of one client's advance / security deposit. Needs: $client, $walletReady, $walletBalances, $walletLedger --}}
<div class="p-4">
    <h6 class="section-title-modern mb-3">
        <i class="fas fa-piggy-bank me-2"></i>Advance &amp; Security Deposit History
    </h6>

    @if(!$walletReady)
        <div class="alert alert-warning mb-0">
            The advance / deposit tables are not created yet. Run <code>php artisan migrate</code> to enable this feature.
        </div>
    @elseif($walletLedger->isEmpty())
        <div class="text-center text-muted py-5">
            <i class="fas fa-piggy-bank fa-2x mb-2 d-block opacity-50"></i>
            No advance or deposit has been received from this client yet.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Receipt</th>
                        <th>Type</th>
                        <th class="text-end">Amount</th>
                        <th>Method</th>
                        <th>Note</th>
                        <th>By</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($walletLedger as $row)
                        @php
                            $rowType = [
                                'received'  => ['success', 'fa-arrow-down', 'Received'],
                                'refunded'  => ['danger', 'fa-arrow-up', 'Refunded'],
                                'applied'   => ['primary', 'fa-file-invoice', 'Adjusted to bill'],
                                'forfeited' => ['dark', 'fa-scissors', 'Deducted (income)'],
                            ][$row->type] ?? ['secondary', 'fa-circle', $row->type];
                        @endphp
                        <tr class="{{ $row->is_voided ? 'table-light text-muted' : '' }}">
                            <td class="text-nowrap">{{ $row->txn_date ? $row->txn_date->format('d M Y') : '-' }}</td>
                            <td class="text-nowrap">
                                @if($row->is_cash_movement)
                                    <a href="{{ route('client-wallet.receipt', $row->id) }}" target="_blank" class="font-monospace small">{{ $row->receipt_number }}</a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-{{ $row->wallet === 'advance' ? 'info' : 'warning' }} me-1">{{ $row->wallet_label }}</span>
                                <span class="text-{{ $rowType[0] }} fw-semibold"><i class="fas {{ $rowType[1] }} me-1"></i>{{ $rowType[2] }}</span>
                                @if($row->type === 'applied' && $row->dueBill)
                                    <div class="small text-muted">{{ $row->dueBill->month_year }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap fw-bold {{ $row->is_credit ? 'text-success' : 'text-danger' }} {{ $row->is_voided ? 'text-decoration-line-through opacity-50' : '' }}">
                                {{ $row->is_credit ? '+' : '−' }} ৳{{ number_format((float) $row->amount, 2) }}
                            </td>
                            <td>
                                @if($row->payment_method)
                                    {{ \App\Models\DueBillPayment::METHOD_LABELS[$row->payment_method] ?? ucfirst($row->payment_method) }}
                                    @if($row->transaction_id)
                                        <div class="small text-muted font-monospace">{{ $row->transaction_id }}</div>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                {{ $row->note }}
                                @if($row->is_voided)
                                    <div class="small text-danger"><i class="fas fa-ban me-1"></i>Cancelled{{ $row->void_reason ? ': ' . $row->void_reason : '' }}</div>
                                @endif
                            </td>
                            <td class="small text-muted">{{ optional($row->creator)->name ?? '-' }}</td>
                            <td class="text-end text-nowrap">
                                @if($row->is_cash_movement && !$row->is_voided)
                                    <a href="{{ route('client-wallet.receipt', ['id' => $row->id, 'print' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-primary" title="Print receipt"><i class="fas fa-print"></i></a>
                                @endif
                                @if(!$row->is_voided && $row->type !== 'applied')
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Cancel this entry" onclick="voidWalletTx({{ $row->id }})"><i class="fas fa-ban"></i></button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($walletLedger->count() >= 100)
            <div class="small text-muted">Showing the latest 100 entries. The full list is in <a href="{{ route('client-wallet.index') }}">Advance &amp; Deposit</a>.</div>
        @endif
    @endif
</div>
