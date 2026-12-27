<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", "Noto Sans Bengali", Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; font-size: 12px; background: #fff; }
        .bar { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #64748b; }
        .tools button { font: inherit; font-weight: 700; padding: 8px 14px; border-radius: 8px; border: 0; background: #E5267B; color: #fff; cursor: pointer; }
        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 14px; }
        .kpi { border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; }
        .kpi span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: #64748b; font-weight: 700; }
        .kpi b { font-size: 15px; }
        h2 { font-size: 13px; margin: 16px 0 6px; }
        .grid2 { display: grid; grid-template-columns: 3fr 2fr; gap: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; }
        td.n, th.n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tfoot td { font-weight: 800; border-top: 2px solid #0f172a; }
        .bills th, .bills td { padding: 5px 4px; }
        .bills th.client { width: 34%; } /* name and address: a wide column keeps the rows low */
        .addr { font-size: 10.5px; color: #475569; overflow-wrap: anywhere; }
        .due { color: #b91c1c; font-weight: 700; }
        .note { background: #fffbeb; border: 1px solid #fde68a; padding: 8px 10px; border-radius: 8px; margin: 10px 0; }
        @media print {
            body { padding: 0; }
            .tools { display: none; }
            tr { page-break-inside: avoid; }
            thead { display: table-header-group; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <div>
            <h1>{{ $title }}</h1>
            <div class="muted">{{ isp_name(null, 'Carnival') }} · printed {{ now()->format('d M Y, h:i A') }}</div>
        </div>
        <div class="tools"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
    </div>

    <div class="kpis">
        <div class="kpi"><span>Billed</span><b>{{ $currency }}{{ number_format($totals['billed'], 2) }}</b><div class="muted">{{ $totals['bills'] }} bills · {{ $totals['clients'] }} clients</div></div>
        <div class="kpi"><span>Collected</span><b>{{ $currency }}{{ number_format($totals['collected'], 2) }}</b><div class="muted">{{ $totals['rate'] }}% of billed</div></div>
        <div class="kpi"><span>Still to collect</span><b class="due">{{ $currency }}{{ number_format($totals['due'], 2) }}</b></div>
        <div class="kpi"><span>Overdue</span><b class="due">{{ $currency }}{{ number_format(collect($aging)->where('key', '!=', 'current')->sum('amount'), 2) }}</b>
            <div class="muted">{{ collect($aging)->where('key', '!=', 'current')->sum('bills') }} bills</div></div>
    </div>

    <div class="grid2">
        <div>
            <h2>Month by month</h2>
            <table>
                <thead><tr><th>Month</th><th class="n">Bills</th><th class="n">Billed</th><th class="n">Collected</th><th class="n">Due</th><th class="n">%</th></tr></thead>
                <tbody>
                    @forelse($monthly as $m)
                        <tr><td>{{ $m['label'] }}</td><td class="n">{{ $m['bills'] }}</td><td class="n">{{ number_format($m['billed'], 2) }}</td>
                            <td class="n">{{ number_format($m['collected'], 2) }}</td><td class="n {{ $m['due'] > 0 ? 'due' : '' }}">{{ number_format($m['due'], 2) }}</td><td class="n">{{ $m['rate'] }}%</td></tr>
                    @empty
                        <tr><td colspan="6" class="muted">No bills.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>
            <h2>How late is the money? (open bills)</h2>
            <table>
                <thead><tr><th>Age</th><th class="n">Bills</th><th class="n">Amount</th></tr></thead>
                <tbody>
                    @foreach($aging as $a)
                        <tr><td>{{ $a['label'] }}</td><td class="n">{{ $a['bills'] }}</td><td class="n">{{ number_format($a['amount'], 2) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <h2>Bills ({{ $bills->count() }})</h2>
    @if($truncated)
        <div class="note">Only the first {{ number_format($limit) }} bills are printed. Narrow the report, or use "Download Excel" for every bill.</div>
    @endif
    <table class="bills">
        <thead>
            <tr><th>#</th><th class="client">Client</th><th>ID</th><th>Phone</th><th>Month</th><th>Due date</th><th class="n">Bill</th><th class="n">Paid</th><th class="n">Due</th><th>Status</th><th>Received by</th></tr>
        </thead>
        <tbody>
            @foreach($bills as $i => $b)
                @php
                    $open = in_array($b->status, \App\Services\DueBillService::OPEN_STATUSES, true);
                    $rem = $open ? max(0, (float) $b->amount - (float) $b->paid_amount) : 0;
                    $late = $open && $b->due_date && $b->due_date->lt(now()->startOfDay());
                @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $b->client_name ?? 'Deleted client' }}@if($address = \App\Services\DueBillListQuery::address($b->client_address))<div class="addr">{{ $address }}</div>@endif</td>
                    <td>{{ $b->client_username }}</td>
                    <td>{{ $b->client_contact }}</td>
                    <td>{{ $b->month_year }}</td>
                    <td>{{ optional($b->due_date)->format('d M Y') }}</td>
                    <td class="n">{{ number_format((float) $b->amount, 2) }}</td>
                    <td class="n">{{ number_format((float) $b->paid_amount, 2) }}</td>
                    <td class="n {{ $rem > 0 ? 'due' : '' }}">{{ number_format($rem, 2) }}</td>
                    <td>{{ !$open ? 'Paid' : ($late ? 'Overdue' : ((float) $b->paid_amount > 0 ? 'Partly paid' : 'Unpaid')) }}</td>
                    <td>{{ $b->received_by_names }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="6">Total ({{ $totals['bills'] }} bills)</td><td class="n">{{ number_format($totals['billed'], 2) }}</td>
                <td class="n">{{ number_format($totals['collected'], 2) }}</td><td class="n">{{ number_format($totals['due'], 2) }}</td><td colspan="2"></td></tr>
        </tfoot>
    </table>
    <script>
        // opened from the report's Print / PDF button: show the print dialog straight away
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    </script>
</body>
</html>
