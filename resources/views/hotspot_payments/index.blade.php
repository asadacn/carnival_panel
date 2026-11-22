@extends('layouts.app')
@section('title')
    Hotspot Collections
@endsection
@section('content')
<section class="section">
    <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h1 class="page-title-heading">
            <span class="page-title-icon"><i class="fas fa-coins"></i></span>
            Hotspot Collections
        </h1>
        <a href="{{ route('hotspotClients.index') }}" class="btn btn-light border shadow-sm"><i class="fas fa-arrow-left me-1"></i> Hotspot clients</a>
    </div>

    <div class="section-body">
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="hp-kpi"><span>Today</span><b>৳{{ number_format($today['total']) }}</b><small>{{ $today['count'] }} renewal{{ $today['count'] == 1 ? '' : 's' }}</small></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="hp-kpi hp-kpi-main"><span>{{ $from->format('d M') }} – {{ $to->format('d M Y') }}</span><b>৳{{ number_format($totals['total']) }}</b><small>{{ $totals['count'] }} renewal{{ $totals['count'] == 1 ? '' : 's' }}</small></div>
            </div>
            <div class="col-12 col-lg-6">
                <div class="hp-kpi">
                    <span>By payment method ({{ $from->format('d M') }} – {{ $to->format('d M') }})</span>
                    <div class="d-flex flex-wrap gap-3 mt-1">
                        @forelse($totals['by_method'] as $m => $amt)
                            <div><small class="text-muted">{{ $methods[$m] ?? $m }}</small><div class="fw-bold">৳{{ number_format($amt) }}</div></div>
                        @empty
                            <small class="text-muted">No collections in this period.</small>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white border-0 pt-4">
                <form method="GET" action="{{ route('hotspotPayments.index') }}" class="row g-2 align-items-end">
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-bold mb-1" for="hpFrom">From</label>
                        <input type="date" id="hpFrom" name="from" class="form-control form-control-sm" value="{{ $from->toDateString() }}">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-bold mb-1" for="hpTo">To</label>
                        <input type="date" id="hpTo" name="to" class="form-control form-control-sm" value="{{ $to->toDateString() }}">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-bold mb-1" for="hpMethod">Paid by</label>
                        <select id="hpMethod" name="method" class="form-select form-select-sm">
                            <option value="">All</option>
                            @foreach($methods as $k => $label)
                                <option value="{{ $k }}" {{ request('method') === $k ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold mb-1" for="hpSearch">Client</label>
                        <input type="search" id="hpSearch" name="search" class="form-control form-control-sm" placeholder="Name or phone" value="{{ request('search') }}">
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <button class="btn btn-primary btn-sm flex-grow-1 text-nowrap"><i class="fas fa-filter me-1"></i> Show</button>
                        <a href="{{ route('hotspotPayments.index') }}" class="btn btn-light btn-sm border text-nowrap">This month</a>
                    </div>
                </form>
                <div class="d-flex flex-wrap gap-1 mt-2">
                    @php
                        $quick = [
                            'Today' => [now()->toDateString(), now()->toDateString()],
                            'Yesterday' => [now()->subDay()->toDateString(), now()->subDay()->toDateString()],
                            'Last month' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
                        ];
                    @endphp
                    @foreach($quick as $label => [$qf, $qt])
                        <a href="{{ route('hotspotPayments.index', ['from' => $qf, 'to' => $qt]) }}" class="btn btn-sm btn-outline-secondary rounded-pill py-0">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="card-body p-0">
                @if($payments->isEmpty())
                    <div class="text-center text-muted py-5">No renewals in this period.</div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0 small">
                            <thead class="text-uppercase text-secondary">
                                <tr><th class="ps-4">Date</th><th>Client</th><th class="text-end">Amount</th><th>Paid by</th><th>Days</th><th>New expiry</th><th class="pe-4">Received by</th></tr>
                            </thead>
                            <tbody>
                                @foreach($payments as $p)
                                    <tr>
                                        <td class="ps-4 text-nowrap">{{ $p->paid_at->format('d M Y, h:i A') }}</td>
                                        <td>
                                            @if($p->client)
                                                <a href="{{ route('hotspotClients.show', $p->client->id) }}#payments" class="fw-bold">{{ $p->client->name }}</a>
                                                <div class="text-muted">{{ $p->client->contact }}</div>
                                            @else
                                                <span class="text-muted">deleted client</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-bold text-nowrap">৳{{ number_format((float) $p->amount) }}</td>
                                        <td>{{ $p->methodLabel() }}@if($p->transaction_id)<div class="text-muted font-monospace">{{ $p->transaction_id }}</div>@endif</td>
                                        <td>{{ $p->days }}</td>
                                        <td class="text-nowrap">{{ $p->expires_after ? $p->expires_after->format('d M Y') : '—' }}</td>
                                        <td class="pe-4">{{ optional($p->receiver)->name ?: '—' }}@if($p->note)<div class="text-muted">{{ $p->note }}</div>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <td class="ps-4 fw-bold" colspan="2">Total shown ({{ $payments->total() }})</td>
                                    <td class="text-end fw-bold">৳{{ number_format($filteredTotal) }}</td>
                                    <td colspan="4"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="px-4 py-3">{!! $payments->links('pagination::bootstrap-4') !!}</div>
                @endif
            </div>
        </div>
    </div>
</section>

<style>
    .hp-kpi { background:#fff; border-radius:1rem; padding:1rem 1.2rem; box-shadow:0 1px 3px rgba(15,23,42,.06); display:flex; flex-direction:column; border-left:4px solid #94a3b8; height:100%; }
    .hp-kpi-main { border-left-color:#10b981; }
    .hp-kpi span { font-size:.78rem; color:#64748b; font-weight:600; }
    .hp-kpi b { font-size:1.6rem; font-weight:800; color:#0f172a; }
    .hp-kpi small { color:#94a3b8; }
</style>
@endsection
