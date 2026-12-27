@extends('layouts.app')
@section('title') Payment Report @endsection

@section('css')
<style>
    .report-container { padding: 2rem 0; }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        margin-bottom: 1.25rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid #e2e8f0;
    }

    .page-title {
        font-weight: 700;
        color: #1e293b;
        margin: 0;
        font-size: 1.4rem;
        display: flex;
        align-items: center;
        gap: 0.55rem;
        white-space: nowrap;
    }

    .summary-card {
        background: #ffffff;
        border: 1px solid #e9ecef;
        border-radius: 14px;
        padding: 14px 16px;
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 108px;
        color: #1f2937;
        transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
        position: relative;
        overflow: hidden;
        box-shadow: 0 1px 4px rgba(0,0,0,.06);
        height: 100%;
    }

    .summary-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 14px 26px -8px rgba(0,0,0,.14);
        border-color: var(--metric-accent, #E5267B);
    }

    .summary-card::after {
        content: '';
        position: absolute;
        top: -30%;
        right: -20%;
        width: 120px;
        height: 120px;
        border-radius: 50%;
        background: var(--metric-soft, rgba(229, 38, 123,.06));
        filter: blur(12px);
        pointer-events: none;
    }

    .summary-content {
        flex: 1;
        min-width: 0;
        position: relative;
        z-index: 1;
    }

    .summary-content h6 {
        font-weight: 700;
        font-size: 0.73rem;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        opacity: 0.96;
        margin-bottom: 0.45rem;
    }

    .summary-content h3 {
        font-weight: 800;
        font-size: 1.45rem;
        line-height: 1.2;
        margin: 0;
        color: #111827;
        white-space: nowrap;
    }

    .summary-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: var(--metric-soft, rgba(229, 38, 123,.08));
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--metric-accent, #E5267B);
        position: relative;
        z-index: 1;
        flex-shrink: 0;
    }

    .report-box { background: #fff; border: 1px solid #e9ecef; border-radius: 14px; padding: 16px; box-shadow: 0 1px 4px rgba(0,0,0,.06); }
    .report-box-title { font-size: 1rem; font-weight: 700; color: #1e293b; margin: 0 0 12px; }
    .report-box-title i { color: #E5267B; margin-right: 6px; }
    .report-table th { font-size: 0.73rem; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; white-space: nowrap; }
    .report-table td { vertical-align: middle; color: #1f2937; }
</style>
@endsection

@section('content')
<section class="section">
    <div class="report-container">
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chart-bar" style="color:#F0478F;"></i>
                <div>
                    Payments Report
                    <div id="report-subtitle" style="font-size: 0.82rem; font-weight: 500; color: #64748b; margin-top: 2px;">
                        @if(request('from_date') || request('to_date'))
                            {{ request('from_date') ? \Carbon\Carbon::parse(request('from_date'))->format('d M Y') : 'Start' }}
                            – {{ request('to_date') ? \Carbon\Carbon::parse(request('to_date'))->format('d M Y') : 'today' }}
                        @else
                            Showing all payment records
                        @endif
                    </div>
                </div>
            </h1>
            <div class="header-actions">
                <a href="{{ route('due-bill-payments.index') }}" class="btn btn-outline-secondary d-flex align-items-center gap-2" style="border-radius: 8px; font-weight: 600; padding: 0.45rem 0.9rem;">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
        </div>

        @php
            $today = now()->toDateString();
            $quick = [
                'Today'      => ['from_date' => $today, 'to_date' => $today],
                'This month' => ['from_date' => now()->startOfMonth()->toDateString(), 'to_date' => $today],
                'All time'   => [],
            ];
            $dates = array_filter(request()->only('from_date', 'to_date'));
        @endphp
        <form method="GET" action="{{ route('due-bill-payments.report') }}" class="report-box mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label fw-bold" for="from_date">From date</label>
                    <input type="date" id="from_date" name="from_date" class="form-control" value="{{ request('from_date') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label fw-bold" for="to_date">To date</label>
                    <input type="date" id="to_date" name="to_date" class="form-control" value="{{ request('to_date') }}">
                </div>
                @if($tracksReceiver)
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-bold" for="received_by">Received by</label>
                        <select id="received_by" name="received_by" class="form-select">
                            <option value="">Everyone</option>
                            @if(request('received_by') && !$byReceiver->contains(function ($r) { return (string) ($r->received_by ?? 'none') === (string) request('received_by'); }))
                                {{-- chosen person took nothing in this range: keep them selected so the page says who it is about --}}
                                <option value="{{ request('received_by') }}" selected>{{ optional(\App\Models\User::find(request('received_by')))->name ?? 'Not recorded' }}</option>
                            @endif
                            @foreach($byReceiver as $r)
                                @php $key = (string) ($r->received_by ?? 'none'); @endphp
                                <option value="{{ $key }}" {{ (string) request('received_by') === $key ? 'selected' : '' }}>{{ $r->receiver->name ?? 'Not recorded' }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-12 col-md-3">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i> Show</button>
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap mt-3">
                @foreach($quick as $label => $range)
                    <a href="{{ route('due-bill-payments.report', $range) }}" class="btn btn-sm {{ $dates == $range ? 'btn-dark' : 'btn-outline-secondary' }}">{{ $label }}</a>
                @endforeach
            </div>
        </form>

        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="summary-card" style="--metric-accent:#F0478F; --metric-soft:rgba(229, 38, 123,.10);">
                    <div class="summary-content">
                        <h6>Total Amount</h6>
                        <h3>৳ {{ number_format($totalAmount, 0) }}</h3>
                    </div>
                    <div class="summary-icon">
                        <i class="fas fa-receipt fa-lg"></i>
                    </div>
                </div>
            </div>
            @foreach($byMethod as $method => $amount)
                <div class="col-md-3">
                    <div class="summary-card" style="--metric-accent:#10b981; --metric-soft:rgba(16,185,129,.10);">
                        <div class="summary-content">
                            <h6>{{ \App\Models\DueBillPayment::METHOD_LABELS[$method] ?? ucfirst($method) }}</h6>
                            <h3>৳ {{ number_format($amount, 0) }}</h3>
                        </div>
                        <div class="summary-icon">
                            <i class="fas fa-wallet fa-lg"></i>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($byReceiver->isNotEmpty())
            <div class="report-box mb-4">
                <h2 class="report-box-title"><i class="fas fa-user-check"></i> Who received the money</h2>
                <div class="table-responsive">
                    <table class="table report-table mb-0">
                        <thead><tr><th>Received by</th><th class="text-end">Payments</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @foreach($byReceiver as $r)
                                <tr>
                                    <td>
                                        <a href="{{ route('due-bill-payments.report', $dates + ['received_by' => $r->received_by ?? 'none']) }}">{{ $r->receiver->name ?? 'Not recorded' }}</a>
                                        @if(!$r->received_by)<div class="small text-muted">Older payments, before names were saved</div>@endif
                                    </td>
                                    <td class="text-end">{{ number_format($r->payments) }}</td>
                                    <td class="text-end fw-bold">৳ {{ number_format($r->total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="report-box">
            <h2 class="report-box-title"><i class="fas fa-list"></i> Payments ({{ number_format($payments->total()) }})</h2>
            <div class="table-responsive">
                <table class="table report-table mb-0">
                    <thead><tr><th>Date</th><th>Client</th><th>Bill month</th><th>Method</th><th>Received by</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        @forelse($payments as $p)
                            <tr>
                                <td class="text-nowrap">{{ optional($p->payment_date)->format('d M Y') }}@if($p->counted_elsewhere)<small class="d-block text-muted">Counted on {{ $p->counted_elsewhere->format('d M Y') }}</small>@endif</td>
                                <td>{{ $p->client->name ?? 'Deleted client' }}<div class="small text-muted">{{ $p->client->username ?? '' }}</div></td>
                                <td class="text-nowrap">{{ $p->dueBill->month_year ?? '—' }}</td>
                                <td>{{ $p->method_label }}@if($p->transaction_id)<div class="small text-muted">{{ $p->transaction_id }}</div>@endif</td>
                                <td>{{ $p->received_by_name ?? '—' }}</td>
                                <td class="text-end fw-bold text-nowrap"><a href="{{ route('due-bill-payments.show', $p->id) }}">৳ {{ number_format($p->amount, 2) }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No payments in this range.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $payments->links() }}</div>
        </div>
    </div>
</section>
@endsection
