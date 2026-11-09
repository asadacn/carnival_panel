@php
    $ispCode  = $client->isp_code ?? null;
    $ispName  = isp_name($ispCode, 'Carnival Internet');
    $currency = isp_setting('currency_symbol', '৳', $ispCode);
    $isAdvance = $tx->wallet === 'advance';
    $isRefund  = $tx->type === 'refunded';

    if ($isRefund) {
        $title = 'REFUND VOUCHER';
        $titleBn = 'ফেরত ভাউচার';
    } elseif ($isAdvance) {
        $title = 'ADVANCE RECEIPT';
        $titleBn = 'অগ্রিম প্রাপ্তি রসিদ';
    } else {
        $title = 'SECURITY DEPOSIT RECEIPT';
        $titleBn = 'জামানত প্রাপ্তি রসিদ';
    }

    $methodLabel = \App\Models\DueBillPayment::METHOD_LABELS[$tx->payment_method] ?? ucfirst((string) $tx->payment_method);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} {{ $tx->receipt_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; font-family: 'Segoe UI', system-ui, -apple-system, Roboto, 'Noto Sans Bengali', sans-serif; color: #0f172a; }
        .bar { max-width: 760px; margin: 18px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .bar button, .bar a { border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; cursor: pointer; text-decoration: none; font-size: .9rem; }
        .btn-print { background: #2563eb; color: #fff; }
        .btn-back { background: #e2e8f0; color: #334155; }
        .sheet { position: relative; max-width: 760px; margin: 12px auto 40px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 30px 36px; box-shadow: 0 4px 20px rgba(0,0,0,.06); overflow: hidden; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #e2e8f0; padding-bottom: 16px; margin-bottom: 18px; gap: 16px; }
        .brand { display: flex; gap: 12px; align-items: center; }
        .brand img { max-height: 56px; max-width: 150px; object-fit: contain; }
        .brand h1 { font-size: 1.25rem; margin: 0 0 2px; }
        .brand p { margin: 0; color: #64748b; font-size: .8rem; }
        .doc { text-align: right; }
        .doc h2 { margin: 0; font-size: 1.1rem; letter-spacing: .04em; color: {{ $isRefund ? '#b91c1c' : ($isAdvance ? '#0369a1' : '#b45309') }}; }
        .doc .bn { color: #475569; font-size: .85rem; }
        .doc .no { font-family: Consolas, monospace; font-weight: 700; margin-top: 6px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 18px; }
        .box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: .88rem; }
        .box h3 { margin: 0 0 8px; font-size: .7rem; text-transform: uppercase; letter-spacing: .06em; color: #64748b; }
        .row { display: flex; justify-content: space-between; gap: 10px; padding: 2px 0; }
        .row span:first-child { color: #64748b; }
        .row span:last-child { font-weight: 600; text-align: right; }
        .amount { text-align: center; border: 2px dashed #cbd5e1; border-radius: 12px; padding: 16px; margin-bottom: 18px; }
        .amount small { display: block; color: #64748b; text-transform: uppercase; letter-spacing: .06em; font-size: .7rem; }
        .amount strong { font-size: 2rem; }
        .note { font-size: .85rem; color: #334155; background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 10px 14px; margin-bottom: 18px; line-height: 1.55; }
        .sign { display: flex; justify-content: space-between; margin-top: 54px; font-size: .8rem; color: #475569; gap: 24px; }
        .sign div { flex: 1; border-top: 1px solid #94a3b8; padding-top: 6px; text-align: center; }
        .foot { margin-top: 22px; text-align: center; font-size: .75rem; color: #94a3b8; }
        .void { position: absolute; top: 42%; left: 50%; transform: translate(-50%,-50%) rotate(-18deg); font-size: 4rem; font-weight: 900; color: rgba(220,38,38,.18); border: 6px solid rgba(220,38,38,.18); padding: 4px 28px; border-radius: 14px; pointer-events: none; }
        @media (max-width: 600px) { .grid { grid-template-columns: 1fr; } .sheet { padding: 20px; } }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { border: 0; box-shadow: none; margin: 0; max-width: none; padding: 8mm 10mm; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <a class="btn-back" href="{{ route('clients.show', $client->id) }}#wallet">← Back to client</a>
        <button class="btn-print" onclick="window.print()">🖨 Print</button>
    </div>

    <div class="sheet">
        @if($tx->is_voided)
            <div class="void">CANCELLED</div>
        @endif

        <div class="head">
            <div class="brand">
                <img src="{{ isp_logo($ispCode) }}" alt="{{ $ispName }}" onerror="this.style.display='none'">
                <div>
                    <h1>{{ $ispName }}</h1>
                    @if(isp_setting('address', null, $ispCode))<p>{{ isp_setting('address', null, $ispCode) }}</p>@endif
                    @if(isp_setting('phone', null, $ispCode))<p>Phone: {{ isp_setting('phone', null, $ispCode) }}</p>@endif
                </div>
            </div>
            <div class="doc">
                <h2>{{ $title }}</h2>
                <div class="bn">{{ $titleBn }}</div>
                <div class="no">{{ $tx->receipt_number }}</div>
                <div class="bn">Date: {{ $tx->txn_date ? $tx->txn_date->format('d M Y') : '-' }}</div>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <h3>{{ $isRefund ? 'Paid to' : 'Received from' }}</h3>
                <div class="row"><span>Name</span><span>{{ $client->name }}</span></div>
                <div class="row"><span>Customer ID</span><span>{{ $client->username }}</span></div>
                @if($client->contact)<div class="row"><span>Phone</span><span>{{ $client->contact }}</span></div>@endif
                @if($client->address)<div class="row"><span>Address</span><span>{{ $client->address }}</span></div>@endif
            </div>
            <div class="box">
                <h3>Payment details</h3>
                <div class="row"><span>For</span><span>{{ $isAdvance ? 'Advance (অগ্রিম)' : 'Security deposit (জামানত)' }}</span></div>
                <div class="row"><span>Method</span><span>{{ $methodLabel }}</span></div>
                @if($tx->transaction_id)<div class="row"><span>Transaction ID</span><span>{{ $tx->transaction_id }}</span></div>@endif
                <div class="row"><span>Taken by</span><span>{{ optional($tx->creator)->name ?? '-' }}</span></div>
            </div>
        </div>

        <div class="amount">
            <small>{{ $isRefund ? 'Amount refunded' : 'Amount received' }}</small>
            <strong>{{ $currency }} {{ number_format((float) $tx->amount, 2) }}</strong>
        </div>

        @if($tx->note)
            <div class="box" style="margin-bottom:18px;"><h3>Note</h3>{{ $tx->note }}</div>
        @endif

        <div class="grid">
            <div class="box">
                <h3>Current balance (as of {{ now()->format('d M Y') }})</h3>
                <div class="row"><span>Advance (অগ্রিম)</span><span>{{ $currency }} {{ number_format($balances['advance'], 2) }}</span></div>
                <div class="row"><span>Security deposit (জামানত)</span><span>{{ $currency }} {{ number_format($balances['deposit'], 2) }}</span></div>
            </div>
            <div class="note" style="margin:0;">
                @if($isRefund)
                    The client has received the amount above in full.<br>
                    ক্লায়েন্ট উপরের টাকা সম্পূর্ণ বুঝে পেয়েছেন।
                @elseif($isAdvance)
                    This advance will be adjusted against the upcoming monthly bills.<br>
                    এই অগ্রিম আগামী মাসের বিলের সাথে সমন্বয় করা হবে।
                @else
                    This deposit is <b>refundable</b>. It will be returned when the connection is closed, the equipment is returned in good condition and all dues are paid.<br>
                    এই জামানত <b>ফেরতযোগ্য</b>। সংযোগ বন্ধের সময় যন্ত্রপাতি ঠিকমতো ফেরত দিলে এবং সব বকেয়া পরিশোধ করলে এটি ফেরত দেওয়া হবে।
                @endif
            </div>
        </div>

        <div class="sign">
            <div>{{ $isRefund ? 'Client signature (received)' : 'Client signature' }}</div>
            <div>{{ isp_setting('signatory_title', 'Authorized Signatory', $ispCode) }}</div>
        </div>

        <div class="foot">Keep this receipt for your records. · {{ $ispName }}</div>
    </div>

    @if(request()->boolean('print'))
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
    @endif
</body>
</html>
