<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payslip · {{ optional($employee)->name }} · {{ $slip->period_label }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", "Noto Sans Bengali", Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; font-size: 13px; background: #f1f5f9; }
        .sheet { max-width: 760px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 28px; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 16px; flex-wrap: wrap; }
        .brand { display: flex; gap: 12px; align-items: center; }
        .brand img { max-height: 48px; max-width: 140px; object-fit: contain; }
        h1 { font-size: 20px; margin: 0; }
        .muted { color: #64748b; }
        .tag { display: inline-block; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; padding: 4px 10px; border-radius: 99px; }
        .tag.paid { background: #dcfce7; color: #166534; } .tag.partial { background: #fef3c7; color: #92400e; } .tag.unpaid { background: #fee2e2; color: #991b1b; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 24px; margin-bottom: 18px; }
        .grid div { display: flex; justify-content: space-between; gap: 10px; border-bottom: 1px dashed #e2e8f0; padding: 4px 0; }
        .grid span { color: #64748b; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #475569; }
        .n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .total td { font-weight: 800; font-size: 15px; border-top: 2px solid #0f172a; }
        .minus { color: #b91c1c; } .plus { color: #047857; }
        .sign { display: flex; justify-content: space-between; gap: 40px; margin-top: 48px; }
        .sign div { flex: 1; border-top: 1px solid #94a3b8; padding-top: 6px; text-align: center; color: #64748b; font-size: 12px; }
        .tools { max-width: 760px; margin: 0 auto 12px; display: flex; gap: 8px; justify-content: flex-end; }
        .tools button, .tools a { font: inherit; font-weight: 700; padding: 8px 14px; border-radius: 8px; border: 0; background: #2563eb; color: #fff; cursor: pointer; text-decoration: none; }
        .tools a { background: #fff; color: #334155; border: 1px solid #cbd5e1; }
        @media (max-width: 600px) { body { padding: 10px; } .sheet { padding: 16px; } .grid { grid-template-columns: 1fr; } }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: 0; border-radius: 0; padding: 0; max-width: none; }
            .tools { display: none; }
        }
    </style>
</head>
<body>
    <div class="tools">
        <a href="{{ route('salaries.index', ['period' => $slip->period]) }}">← Salary sheet</a>
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <div class="sheet">
        <div class="top">
            <div class="brand">
                @if(isp_logo())<img src="{{ isp_logo() }}" alt="">@endif
                <div>
                    <h1>{{ isp_name() }}</h1>
                    <div class="muted">Salary payslip · {{ $slip->period_label }}</div>
                </div>
            </div>
            <div style="text-align:right">
                <span class="tag {{ $slip->status }}">{{ $slip->status_label }}</span>
                <div class="muted" style="margin-top:6px">Slip #{{ str_pad($slip->id, 5, '0', STR_PAD_LEFT) }}</div>
            </div>
        </div>

        <div class="grid">
            <div><span>Employee</span><b>{{ optional($employee)->name }}</b></div>
            <div><span>Designation</span><b>{{ optional($employee)->designation }}</b></div>
            <div><span>Phone</span><b>{{ optional($employee)->phone ?: '—' }}</b></div>
            <div><span>Joined</span><b>{{ optional(optional($employee)->join_date)->format('d M Y') ?: '—' }}</b></div>
            <div><span>Paid by</span><b>{{ optional($employee)->payment_method_label }}</b></div>
            <div><span>Account</span><b>{{ optional($employee)->payment_account ?: '—' }}</b></div>
        </div>

        <table>
            <thead><tr><th>Earnings &amp; deductions</th><th class="n">Amount (৳)</th></tr></thead>
            <tbody>
                <tr><td>Basic salary</td><td class="n">{{ number_format($slip->basic_salary, 2) }}</td></tr>
                <tr><td>Bonus / overtime</td><td class="n plus">{{ $slip->bonus > 0 ? '+' . number_format($slip->bonus, 2) : '0.00' }}</td></tr>
                <tr><td>Deduction</td><td class="n minus">{{ $slip->deduction > 0 ? '−' . number_format($slip->deduction, 2) : '0.00' }}</td></tr>
                <tr><td>Advance taken back</td><td class="n minus">{{ $slip->advance_deduction > 0 ? '−' . number_format($slip->advance_deduction, 2) : '0.00' }}</td></tr>
                <tr class="total"><td>Net pay</td><td class="n">{{ number_format($slip->net_salary, 2) }}</td></tr>
            </tbody>
        </table>

        <table>
            <thead><tr><th>Paid on</th><th>Method</th><th>Ref</th><th class="n">Amount (৳)</th></tr></thead>
            <tbody>
                @forelse($slip->payments as $p)
                    <tr><td>{{ $p->paid_on->format('d M Y') }}</td><td>{{ $p->method_label }}</td><td>{{ $p->reference ?: '—' }}</td><td class="n">{{ number_format($p->amount, 2) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="muted">Not paid yet.</td></tr>
                @endforelse
                <tr class="total"><td colspan="3">Paid</td><td class="n">{{ number_format($slip->paid_amount, 2) }}</td></tr>
                @if($slip->due > 0)
                    <tr><td colspan="3"><b class="minus">Still due</b></td><td class="n minus"><b>{{ number_format($slip->due, 2) }}</b></td></tr>
                @endif
            </tbody>
        </table>

        @if($slip->note)<p><span class="muted">Note:</span> {{ $slip->note }}</p>@endif
        @if($advanceLeft > 0)<p class="muted">Advance still to be taken back from coming salaries: ৳{{ number_format($advanceLeft, 2) }}</p>@endif

        <div class="sign">
            <div>Employee signature</div>
            <div>Authorised signature</div>
        </div>
        <p class="muted" style="margin-top:18px;font-size:11px">Printed {{ now('Asia/Dhaka')->format('d M Y, h:i A') }}</p>
    </div>
</body>
</html>
