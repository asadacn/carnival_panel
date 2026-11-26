@extends('layouts.app')

@section('title')
    Edit Bill
@endsection

@section('css')
<style>
    .eb-page { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --soft:#f8fafc; max-width:820px; }
    .eb-head { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
    .eb-head h1 { font-size:1.4rem; font-weight:800; color:var(--ink); margin:0; }
    .eb-head p { margin:4px 0 0; color:var(--muted); font-size:.9rem; }
    .eb-page a.eb-link { display:inline-flex; gap:8px; align-items:center; height:40px; padding:0 14px; border-radius:10px; border:1px solid var(--line); background:#fff; color:#334155; font-weight:600; text-decoration:none; font-size:.88rem; }
    .eb-card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:18px; }
    .eb-figs { display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; margin-bottom:16px; }
    .eb-fig { background:var(--soft); border:1px solid var(--line); border-radius:10px; padding:10px 12px; }
    .eb-fig span { display:block; font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); }
    .eb-fig strong { font-size:1.05rem; color:var(--ink); }
    .eb-field { margin-bottom:14px; }
    .eb-field label { font-size:.82rem; font-weight:700; color:#334155; margin-bottom:5px; display:block; }
    .eb-field .form-control { height:44px; border-radius:10px; border:1.5px solid #cbd5e1; }
    .eb-field textarea.form-control { height:auto; }
    .eb-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
    @media (max-width: 575px) { .eb-row, .eb-figs { grid-template-columns:1fr; } }
    .eb-hint { font-size:.78rem; color:var(--muted); margin-top:4px; }
    .eb-error { font-size:.8rem; color:#b91c1c; font-weight:600; margin-top:4px; }
    .eb-note { background:#FEF4F9; color:#C21766; border-radius:10px; padding:10px 12px; font-size:.84rem; margin-bottom:16px; display:flex; gap:8px; }
    .eb-page button.eb-save { height:44px; border-radius:10px; padding:0 20px; font-weight:700; background:#E5267B; border:0; color:#fff; transform:none; }
    .eb-page a.eb-cancel { height:44px; border-radius:10px; padding:0 18px; font-weight:600; border:1px solid var(--line); color:#334155; display:inline-flex; align-items:center; text-decoration:none; }
</style>
@endsection

@section('content')
@php
    $paid = round((float) $bill->paid_amount, 2);
    $cur = isp_setting('currency_symbol', '৳', $bill->client->isp_code ?? null);
@endphp
<div class="container-fluid py-4 eb-page">
    <div class="eb-head">
        <div>
            <h1>Edit bill · {{ $bill->month_year }}</h1>
            <p>{{ $bill->client->name ?? 'Client' }} ({{ $bill->client->username ?? '—' }})</p>
        </div>
        <a href="{{ route('due-bills.show', $bill->id) }}" class="eb-link"><i class="fas fa-arrow-left"></i> Back to bill</a>
    </div>

    <div class="eb-card">
        <div class="eb-figs">
            <div class="eb-fig"><span>Bill</span><strong>{{ $cur }}{{ number_format($bill->amount, 2) }}</strong></div>
            <div class="eb-fig"><span>Paid</span><strong>{{ $cur }}{{ number_format($paid, 2) }}</strong></div>
            <div class="eb-fig"><span>Status</span><strong>{{ ucfirst(str_replace('_', ' ', $bill->status)) }}</strong></div>
        </div>

        <div class="eb-note"><i class="fas fa-info-circle mt-1"></i>
            <div>The status follows the payments: to mark this bill paid, use <b>Collect</b> on the bill page.
                @if($paid > 0) The amount cannot go below what has been paid ({{ $cur }}{{ number_format($paid, 2) }}).@endif</div>
        </div>

        <form action="{{ route('due-bills.update', $bill->id) }}" method="POST" id="eb-form">
            @csrf
            @method('PUT')

            <div class="eb-field">
                <label for="amount">Amount</label>
                <input type="number" name="amount" id="amount" class="form-control" value="{{ old('amount', $bill->amount) }}" min="{{ max(0.01, $paid) }}" step="0.01" inputmode="decimal" required>
                <div class="eb-hint" id="eb-amount-hint">&nbsp;</div>
                @error('amount')<div class="eb-error">{{ $message }}</div>@enderror
            </div>

            <div class="eb-row">
                <div class="eb-field">
                    <label for="bill_date">Bill date</label>
                    <input type="date" name="bill_date" id="bill_date" class="form-control" value="{{ old('bill_date', optional($bill->bill_date)->format('Y-m-d')) }}" required>
                    @error('bill_date')<div class="eb-error">{{ $message }}</div>@enderror
                </div>
                <div class="eb-field">
                    <label for="due_date">Due date</label>
                    <input type="date" name="due_date" id="due_date" class="form-control" value="{{ old('due_date', optional($bill->due_date)->format('Y-m-d')) }}" required>
                    @error('due_date')<div class="eb-error">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="eb-field">
                <label for="notes">Note</label>
                <textarea name="notes" id="notes" class="form-control" rows="3">{{ old('notes', $bill->notes) }}</textarea>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="eb-save"><i class="fas fa-check me-1"></i> Save changes</button>
                <a href="{{ route('due-bills.show', $bill->id) }}" class="eb-cancel">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
    @include('due_bills.partials.flash')
<script>
    (function () {
        var paid = {{ $paid }}, original = {{ round((float) $bill->amount, 2) }}, cur = @json($cur);
        var input = document.getElementById('amount'), hint = document.getElementById('eb-amount-hint');
        function fmt(n) { return cur + (Math.round(n * 100) / 100).toLocaleString('en-IN'); }
        function update() {
            var v = parseFloat(input.value) || 0;
            if (v === original) { hint.innerHTML = '&nbsp;'; hint.className = 'eb-hint'; return; }
            if (v < paid) { hint.textContent = 'Too low: ' + fmt(paid) + ' has already been paid.'; hint.className = 'eb-hint text-danger fw-bold'; return; }
            var due = v - paid;
            hint.textContent = due <= 0 ? 'This bill will become fully paid.' : 'After saving, ' + fmt(due) + ' will be due.';
            hint.className = 'eb-hint';
        }
        input.addEventListener('input', update);
        update();
    })();
</script>
@endsection
