{{-- Renewals of one hotspot client with the money taken. --}}
<div class="hc-card mb-4" id="payments">
    <div class="hc-card-head">
        <h5><i class="fas fa-coins"></i> Payments</h5>
        <span class="small text-muted">{{ $payments->count() }} renewal{{ $payments->count() == 1 ? '' : 's' }} · <b class="text-dark">৳{{ number_format($paymentsTotal) }}</b> paid</span>
    </div>
    <div>
        @if($payments->isEmpty())
            <div class="hc-empty">No payments yet. Press <b>Renew</b> to renew the package and save what was received.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 small hc-table">
                    <thead class="text-uppercase text-secondary">
                        <tr><th class="ps-4">Date</th><th class="text-end">Amount</th><th>Paid by</th><th>Days</th><th>Expiry</th><th>Received by</th><th class="pe-4"></th></tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $i => $p)
                            <tr>
                                <td class="ps-4 text-nowrap">{{ $p->paid_at->format('d M Y, h:i A') }}</td>
                                <td class="text-end fw-bold text-nowrap">৳{{ number_format((float) $p->amount) }}</td>
                                <td>{{ $p->methodLabel() }}@if($p->transaction_id)<div class="text-muted font-monospace">{{ $p->transaction_id }}</div>@endif</td>
                                <td>{{ $p->days }}</td>
                                <td class="text-nowrap">
                                    <span class="text-muted">{{ $p->expires_before ? $p->expires_before->format('d M') : '—' }}</span> → <b>{{ $p->expires_after ? $p->expires_after->format('d M Y') : '—' }}</b>
                                </td>
                                <td>{{ optional($p->receiver)->name ?: '—' }}@if($p->note)<div class="text-muted">{{ $p->note }}</div>@endif</td>
                                <td class="pe-4 text-end">
                                    @if($i === 0)
                                        <form method="POST" action="{{ route('hotspotPayments.destroy', $p->id) }}" class="m-0"
                                              onsubmit="return confirm('Undo this renewal? ৳{{ number_format((float) $p->amount) }} is removed from collections and the expiry goes back to {{ $p->expires_before ? $p->expires_before->format('d M Y') : 'none' }}.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="Undo this renewal (made by mistake)"><i class="fas fa-undo"></i> Undo</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if($extensions->isNotEmpty())
            <div class="px-4 pt-3 pb-3 border-top">
                <div class="small fw-bold text-muted mb-2"><i class="fas fa-hourglass-half text-warning me-1"></i> Pay later extensions</div>
                @foreach($extensions as $e)
                    <div class="small d-flex flex-wrap gap-2 mb-1">
                        <span class="text-nowrap">{{ $e->created_at->format('d M Y') }}</span>
                        <span>· {{ $e->days }} day{{ $e->days > 1 ? 's' : '' }}, till {{ $e->ends_at ? $e->ends_at->format('d M') : '—' }}</span>
                        <span class="text-muted">· {{ optional($e->giver)->name ?: '—' }}</span>
                        @if($e->note)<span class="text-muted">· {{ $e->note }}</span>@endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
