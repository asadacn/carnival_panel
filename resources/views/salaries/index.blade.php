@extends('layouts.app')

@section('title')
    Salary sheet · {{ $periodLabel }}
@endsection

@section('css')
    @include('employees.partials.styles')
@endsection

@section('content')
@php
    $money = function ($v) { return '৳' . number_format((float) $v, 0); };
    $money2 = function ($v) { return number_format((float) $v, 2); };
    $keep = function (array $over) use ($period, $filters) {
        return route('salaries.index', array_filter(array_merge(['period' => $period, 'q' => $filters['q'], 'status' => $filters['status']], $over), function ($v) { return $v !== '' && $v !== 'all' && $v !== null; }));
    };
@endphp
<div class="container-fluid py-4 db-page" id="hr-sheet">

    <div class="db-head">
        <div>
            <h1><i class="fas fa-money-check-alt"></i> Salary sheet</h1>
            <p>Make each month's salary in one click, then pay it fully or in parts.</p>
        </div>
        <div class="db-head-actions">
            <a href="{{ route('employees.index') }}" class="db-hbtn"><i class="fas fa-id-badge"></i> Employees</a>
            <a href="{{ route('salary-advances.index') }}" class="db-hbtn"><i class="fas fa-hand-holding-usd"></i> Advances</a>
            <a href="{{ route('salaries.report', ['period' => $period]) }}" class="db-hbtn"><i class="fas fa-chart-bar"></i> Report</a>
            <a href="{{ route('salaries.export', ['period' => $period]) }}" class="db-hbtn"><i class="fas fa-file-csv"></i> CSV</a>
        </div>
    </div>

    <div class="db-kpis">
        <div class="db-kpi" style="--db-kpi:#E5267B;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-wallet"></i> Net payroll</span>
            <span class="db-kpi-value">{{ $money($summary['net']) }}</span>
            <span class="db-kpi-sub">{{ $summary['employees'] }} employee{{ $summary['employees'] === 1 ? '' : 's' }}
                @if($summary['bonus'] > 0) · +{{ $money($summary['bonus']) }} bonus @endif</span>
        </div>
        <a href="{{ $keep(['status' => 'paid']) }}" class="db-kpi {{ $filters['status'] === 'paid' ? 'is-active' : '' }}" style="--db-kpi:#059669">
            <span class="db-kpi-label"><i class="fas fa-check-circle"></i> Paid</span>
            <span class="db-kpi-value">{{ $money($summary['paid']) }}</span>
            <span class="db-kpi-bar" aria-hidden="true"><span style="width:{{ $summary['rate'] }}%"></span></span>
            <span class="db-kpi-sub">{{ $summary['rate'] }}% of payroll</span>
        </a>
        <a href="{{ $keep(['status' => 'open']) }}" class="db-kpi {{ $filters['status'] === 'open' ? 'is-active' : '' }}" style="--db-kpi:#dc2626">
            <span class="db-kpi-label"><i class="fas fa-exclamation-circle"></i> Still to pay</span>
            <span class="db-kpi-value">{{ $money($summary['due']) }}</span>
            <span class="db-kpi-sub">{{ $summary['unpaid_count'] }} unpaid · {{ $summary['partial_count'] }} partly paid</span>
        </a>
        <div class="db-kpi" style="--db-kpi:#b45309;cursor:default">
            <span class="db-kpi-label"><i class="fas fa-cut"></i> Cuts this month</span>
            <span class="db-kpi-value">{{ $money($summary['deduction'] + $summary['advance']) }}</span>
            <span class="db-kpi-sub">{{ $money($summary['advance']) }} advance · {{ $money($summary['deduction']) }} other</span>
        </div>
    </div>

    @if($missing > 0)
        <div class="hr-banner {{ $summary['employees'] > 0 ? 'is-amber' : '' }}">
            <span><i class="fas fa-layer-group me-1"></i>
                @if($summary['employees'] === 0)
                    No salary made for <strong>{{ $periodLabel }}</strong> yet. <strong>{{ $missing }}</strong> active employee{{ $missing === 1 ? '' : 's' }} will be added with their monthly salary (open advances are cut automatically).
                @else
                    <strong>{{ $missing }}</strong> active employee{{ $missing === 1 ? ' is' : 's are' }} not on this sheet yet (new joiners or re-activated).
                @endif
            </span>
            <form method="POST" action="{{ route('salaries.generate') }}" data-once>
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold"><i class="fas fa-magic me-1"></i>
                    {{ $summary['employees'] === 0 ? 'Make ' . $periodLabel . ' salary' : 'Add ' . $missing . ' to sheet' }}</button>
            </form>
        </div>
    @endif

    <form method="GET" action="{{ route('salaries.index') }}" class="db-hub" data-hr-filters role="search">
        <input type="hidden" name="status" value="{{ $filters['status'] !== 'all' ? $filters['status'] : '' }}">
        <div class="db-toolbar">
            <div class="hr-month" title="Month">
                <a href="{{ $keep(['period' => $prev]) }}" aria-label="Previous month"><i class="fas fa-chevron-left"></i></a>
                <label for="hr-period" class="visually-hidden">Month</label>
                <input type="month" id="hr-period" name="period" value="{{ $period }}" required>
                <a href="{{ $keep(['period' => $next]) }}" aria-label="Next month"><i class="fas fa-chevron-right"></i></a>
            </div>
            <div class="db-search">
                <i class="fas fa-search"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search name, phone, designation…" autocomplete="off" spellcheck="false" aria-label="Search salary sheet">
                <button type="button" class="db-search-clear d-none" data-hr-clear-search title="Clear search" aria-label="Clear search"><i class="fas fa-times-circle"></i></button>
            </div>
        </div>
        <div class="db-chips" aria-label="Payment status">
            @foreach(['open' => ['To pay', '#E5267B'], 'unpaid' => ['Unpaid', '#f87171'], 'partial' => ['Partly paid', '#f59e0b'], 'paid' => ['Paid', '#10b981'], 'all' => ['All', null]] as $k => [$label, $dot])
                <a class="db-chip {{ $filters['status'] === $k ? 'is-active' : '' }}" href="{{ $keep(['status' => $k]) }}">
                    @if($dot)<span class="db-chip-dot" style="background:{{ $dot }}"></span>@endif {{ $label }} <span class="db-chip-n">{{ $counts[$k] }}</span>
                </a>
            @endforeach
        </div>
        @if($filters['q'] !== '')
            <div class="db-summary"><span><strong>{{ $slips->count() }}</strong> shown for “{{ $filters['q'] }}”</span>
                <a href="{{ $keep(['q' => '']) }}" class="small fw-semibold"><i class="fas fa-undo me-1"></i>Clear search</a></div>
        @endif
    </form>

    <div class="db-table-card">
        <div class="table-responsive">
            <table class="table db-table hr-table">
                <thead>
                    <tr>
                        <th class="hr-col-emp">Employee</th>
                        <th class="hr-col-parts">Basic · bonus · cuts</th>
                        <th class="hr-col-net">Net · paid</th>
                        <th class="hr-col-status">Status</th>
                        <th class="hr-col-act text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($slips as $s)
                    @php
                        $e = $s->employee;
                        $pct = $s->net_salary > 0 ? min(100, round($s->paid_amount / $s->net_salary * 100)) : 100;
                        $data = [
                            'id' => $s->id, 'name' => optional($e)->name, 'period' => $periodLabel,
                            'basic' => $s->basic_salary, 'bonus' => $s->bonus, 'deduction' => $s->deduction, 'advance' => $s->advance_deduction,
                            'advanceOpen' => $advanceOpen[$s->id] ?? 0, 'net' => $s->net_salary, 'paid' => $s->paid_amount, 'due' => $s->due,
                            'note' => $s->note, 'method' => optional($e)->payment_method ?: 'cash', 'account' => optional($e)->payment_account,
                            'payUrl' => route('salaries.pay', $s), 'adjustUrl' => route('salaries.adjust', $s),
                            'payments' => $s->payments->map(function ($p) { return [
                                'date' => $p->paid_on->format('d M Y'), 'amount' => $p->amount, 'method' => $p->method_label,
                                'ref' => $p->reference, 'deleteUrl' => route('salary-payments.destroy', $p),
                            ]; })->values(),
                        ];
                    @endphp
                    <tr data-slip='@json($data)'>
                        <td class="hr-td-main">
                            <div class="db-client">
                                <span class="db-avatar {{ optional($e)->isActive() ? '' : 'is-inactive' }}">{{ optional($e)->initials }}</span>
                                <div class="db-client-body">
                                    <a href="{{ $e ? route('employees.show', $e) : '#' }}" class="db-client-name">{{ optional($e)->name ?? 'Deleted employee' }}</a>
                                    <div class="db-client-meta">
                                        <span>{{ optional($e)->designation }}</span>
                                        @if($e && $e->payment_account)<span>{{ $e->payment_method_label }}: {{ $e->payment_account }}</span>@endif
                                        @if($e && !$e->isActive())<span class="db-tag">Inactive</span>@endif
                                    </div>
                                    @if($s->note)<div class="hr-sub mt-1"><i class="far fa-sticky-note me-1"></i>{{ $s->note }}</div>@endif
                                </div>
                            </div>
                        </td>
                        <td class="hr-td-wide" data-label="Breakdown">
                            <div class="hr-parts">
                                <span>Basic</span><b>{{ $money2($s->basic_salary) }}</b>
                                @if($s->bonus > 0)<span>Bonus</span><b class="is-plus">+{{ $money2($s->bonus) }}</b>@endif
                                @if($s->deduction > 0)<span>Deduction</span><b class="is-minus">−{{ $money2($s->deduction) }}</b>@endif
                                @if($s->advance_deduction > 0)<span>Advance cut</span><b class="is-minus">−{{ $money2($s->advance_deduction) }}</b>@endif
                            </div>
                        </td>
                        <td class="hr-td-wide" data-label="Net · paid">
                            <div class="db-money">
                                <div class="db-money-top">
                                    <span class="db-money-due {{ $s->due <= 0 ? 'is-zero' : '' }}">{{ $s->due > 0 ? '৳' . $money2($s->due) . ' due' : 'Paid' }}</span>
                                    <span class="db-money-of">of ৳{{ $money2($s->net_salary) }}</span>
                                </div>
                                <div class="db-bar"><span style="width:{{ $pct }}%"></span></div>
                                @if($s->paid_amount > 0)<div class="hr-sub mt-1">Paid ৳{{ $money2($s->paid_amount) }} · {{ $s->payments->count() }} payment{{ $s->payments->count() === 1 ? '' : 's' }}</div>@endif
                            </div>
                        </td>
                        <td class="hr-td-status"><span class="db-pill is-{{ $s->status }}">{{ $s->status_label }}</span></td>
                        <td class="hr-td-wide">
                            <div class="db-actions">
                                @if($s->due > 0)
                                    <button type="button" class="db-act is-collect" data-hr-pay><i class="fas fa-money-bill-wave"></i> Pay</button>
                                @elseif($s->payments->isNotEmpty())
                                    <button type="button" class="db-act" data-hr-pay title="Payments"><i class="fas fa-receipt"></i><span class="d-md-none">Payments</span></button>
                                @endif
                                <button type="button" class="db-act" data-hr-adjust title="Bonus / deduction"><i class="fas fa-sliders-h"></i><span class="d-md-none">Adjust</span></button>
                                <a class="db-act" href="{{ route('salaries.payslip', $s) }}" target="_blank" rel="noopener" title="Payslip"><i class="fas fa-print"></i><span class="d-none d-sm-inline d-md-none">Payslip</span></a>
                                @if($s->payments->isEmpty())
                                    <form method="POST" action="{{ route('salaries.destroy', $s) }}" class="m-0"
                                          data-confirm="{{ optional($e)->name }} will be removed from the {{ $periodLabel }} sheet. You can add them again with “Make salary”."
                                          data-confirm-title="Remove from sheet?" data-confirm-ok="Remove">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="db-act" title="Remove from this month"><i class="fas fa-trash text-danger"></i></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="hr-empty">
                        <div class="db-empty">
                            <i class="fas fa-money-check-alt"></i>
                            @if($counts['all'] === 0 && $filters['q'] === '')
                                <strong>No salary for {{ $periodLabel }} yet</strong>
                                @if($missing > 0) Click “Make {{ $periodLabel }} salary” above. @else Add employees first. <div class="mt-3"><a href="{{ route('employees.create') }}" class="btn btn-primary btn-sm">New employee</a></div> @endif
                            @else
                                <strong>Nothing matches</strong> Try another search or status.
                            @endif
                        </div>
                    </td></tr>
                @endforelse
                </tbody>
                @if($slips->count() > 1)
                    <tfoot class="hr-foot">
                        <tr>
                            <td class="text-end fw-bold" style="padding:12px">Shown: {{ $slips->count() }}</td>
                            <td style="padding:12px" class="hr-sub">Basic ৳{{ $money2($slips->sum('basic_salary')) }}</td>
                            <td style="padding:12px" class="fw-bold">৳{{ $money2($slips->sum('net_salary')) }} <span class="hr-sub fw-normal">· paid ৳{{ $money2($slips->sum('paid_amount')) }}</span></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

{{-- Pay dialog --}}
<div class="modal fade hr-modal" id="hr-pay-modal" tabindex="-1" aria-labelledby="hr-pay-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form method="POST" class="modal-content" id="hr-pay-form" data-once>
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="hr-pay-title"><i class="fas fa-money-bill-wave text-success me-2"></i>Pay salary</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="hr-due-box">
                    <span>Net <b data-f="net"></b></span><span>Paid <b data-f="paid"></b></span><span>Due <b class="text-danger" data-f="due"></b></span>
                </div>
                <div id="hr-pay-history" class="d-none">
                    <div class="hr-sub fw-semibold mb-1">Payments so far</div>
                    <ul class="hr-paylist" id="hr-pay-list"></ul>
                </div>
                <div id="hr-pay-fields">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label" for="pay-amount">Amount (৳)</label>
                            <input type="number" id="pay-amount" name="amount" class="form-control" min="0.01" step="0.01" required inputmode="decimal">
                            <div class="hr-quick"><button type="button" class="hr-quick-btn" data-hr-amt="full">Full due</button><button type="button" class="hr-quick-btn" data-hr-amt="half">Half</button></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="pay-date">Paid on</label>
                            <input type="date" id="pay-date" name="paid_on" class="form-control" required value="{{ $today }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="pay-method">Method</label>
                            <select id="pay-method" name="method" class="form-select" required>
                                @foreach($methods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="pay-ref">Txn ID / ref</label>
                            <input type="text" id="pay-ref" name="reference" class="form-control" maxlength="100" placeholder="Optional">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="pay-note">Note</label>
                            <input type="text" id="pay-note" name="note" class="form-control" maxlength="255" placeholder="Optional">
                        </div>
                    </div>
                    <p class="hr-sub mt-3 mb-0"><i class="fas fa-book me-1"></i>Also recorded in Daily Expenses → Salary &amp; Wages.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-success fw-semibold" id="hr-pay-submit"><i class="fas fa-check me-1"></i>Save payment</button>
            </div>
        </form>
    </div>
</div>

{{-- Adjust dialog --}}
<div class="modal fade hr-modal" id="hr-adjust-modal" tabindex="-1" aria-labelledby="hr-adjust-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form method="POST" class="modal-content" id="hr-adjust-form" data-once>
            @csrf @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="hr-adjust-title"><i class="fas fa-sliders-h text-primary me-2"></i>Adjust salary</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="adj-basic">Basic salary</label>
                        <input type="number" id="adj-basic" name="basic_salary" class="form-control" min="0" step="0.01" required inputmode="decimal">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="adj-bonus">Bonus / overtime (+)</label>
                        <input type="number" id="adj-bonus" name="bonus" class="form-control" min="0" step="0.01" inputmode="decimal">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="adj-deduction">Deduction (−)</label>
                        <input type="number" id="adj-deduction" name="deduction" class="form-control" min="0" step="0.01" inputmode="decimal">
                        <div class="form-text">Absence, fine, damage…</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="adj-advance">Advance cut (−)</label>
                        <input type="number" id="adj-advance" name="advance_deduction" class="form-control" min="0" step="0.01" inputmode="decimal">
                        <div class="form-text" id="adj-advance-help"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="adj-note">Note</label>
                        <input type="text" id="adj-note" name="note" class="form-control" maxlength="255" placeholder="e.g. Eid bonus, 2 days absent">
                    </div>
                </div>
                <div class="hr-net-preview" id="adj-preview"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-semibold" id="adj-submit"><i class="fas fa-save me-1"></i>Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
    @include('employees.partials.scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var fmt = function (n) { return '৳' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
        var rowData = function (btn) { try { return JSON.parse(btn.closest('tr').dataset.slip); } catch (e) { return null; } };
        var csrf = '{{ csrf_token() }}';

        // ── Pay ──
        var payModalEl = document.getElementById('hr-pay-modal');
        var payForm = document.getElementById('hr-pay-form');
        var cur = null;
        document.querySelectorAll('[data-hr-pay]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                cur = rowData(btn); if (!cur) { return; }
                payForm.action = cur.payUrl;
                document.getElementById('hr-pay-title').innerHTML = '<i class="fas fa-money-bill-wave text-success me-2"></i>' + esc(cur.name) + ' · ' + esc(cur.period);
                payForm.querySelector('[data-f="net"]').textContent = fmt(cur.net);
                payForm.querySelector('[data-f="paid"]').textContent = fmt(cur.paid);
                payForm.querySelector('[data-f="due"]').textContent = fmt(cur.due);
                var amt = document.getElementById('pay-amount');
                amt.value = cur.due > 0 ? Number(cur.due).toFixed(2) : '';
                amt.max = Number(cur.due).toFixed(2);
                document.getElementById('pay-method').value = cur.method || 'cash';
                document.getElementById('pay-ref').value = '';
                document.getElementById('pay-note').value = '';
                var canPay = cur.due > 0;
                document.getElementById('hr-pay-fields').classList.toggle('d-none', !canPay);
                document.getElementById('hr-pay-submit').classList.toggle('d-none', !canPay);
                amt.disabled = !canPay;

                var list = document.getElementById('hr-pay-list');
                list.innerHTML = '';
                (cur.payments || []).forEach(function (p) {
                    var li = document.createElement('li');
                    li.innerHTML = '<span><b>' + fmt(p.amount) + '</b> · ' + esc(p.method) + ' · ' + esc(p.date) + (p.ref ? ' · <span class="hr-sub">' + esc(p.ref) + '</span>' : '') + '</span>'
                        + '<form method="POST" action="' + esc(p.deleteUrl) + '" data-confirm="Remove this payment of ' + esc(fmt(p.amount)) + '? Its Daily Expenses entry is removed too." data-confirm-ok="Remove">'
                        + '<input type="hidden" name="_token" value="' + csrf + '"><input type="hidden" name="_method" value="DELETE">'
                        + '<button type="submit" title="Remove payment"><i class="fas fa-undo me-1"></i>Undo</button></form>';
                    list.appendChild(li);
                });
                document.getElementById('hr-pay-history').classList.toggle('d-none', !(cur.payments || []).length);
                bootstrap.Modal.getOrCreateInstance(payModalEl).show();
            });
        });
        payForm.querySelectorAll('[data-hr-amt]').forEach(function (b) {
            b.addEventListener('click', function () {
                if (!cur) { return; }
                document.getElementById('pay-amount').value = (b.dataset.hrAmt === 'half' ? Math.round(cur.due / 2 * 100) / 100 : cur.due).toFixed(2);
            });
        });
        payModalEl.addEventListener('shown.bs.modal', function () { var a = document.getElementById('pay-amount'); if (!a.disabled) { a.focus(); a.select(); } });

        // ── Adjust ──
        var adjModalEl = document.getElementById('hr-adjust-modal');
        var adjForm = document.getElementById('hr-adjust-form');
        var adj = null;
        var f = function (id) { return document.getElementById(id); };
        var preview = function () {
            if (!adj) { return; }
            var net = (+f('adj-basic').value || 0) + (+f('adj-bonus').value || 0) - (+f('adj-deduction').value || 0) - (+f('adj-advance').value || 0);
            var bad = null;
            if ((+f('adj-advance').value || 0) > adj.advanceOpen + 0.004) { bad = 'Only ' + fmt(adj.advanceOpen) + ' advance is open.'; }
            else if (net < -0.004) { bad = 'Cuts are more than the salary.'; }
            else if (net + 0.004 < adj.paid) { bad = 'Already paid ' + fmt(adj.paid) + '; net cannot go below that.'; }
            var p = f('adj-preview');
            p.classList.toggle('is-bad', !!bad);
            p.innerHTML = bad ? '<i class="fas fa-exclamation-triangle me-1"></i>' + esc(bad)
                : 'Net pay <b>' + fmt(net) + '</b>' + (adj.paid > 0 ? ' · still due <b>' + fmt(Math.max(0, net - adj.paid)) + '</b>' : '');
            f('adj-submit').disabled = !!bad;
        };
        document.querySelectorAll('[data-hr-adjust]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                adj = rowData(btn); if (!adj) { return; }
                adjForm.action = adj.adjustUrl;
                f('hr-adjust-title').innerHTML = '<i class="fas fa-sliders-h text-primary me-2"></i>' + esc(adj.name) + ' · ' + esc(adj.period);
                f('adj-basic').value = Number(adj.basic).toFixed(2);
                f('adj-bonus').value = adj.bonus > 0 ? Number(adj.bonus).toFixed(2) : '';
                f('adj-deduction').value = adj.deduction > 0 ? Number(adj.deduction).toFixed(2) : '';
                f('adj-advance').value = adj.advance > 0 ? Number(adj.advance).toFixed(2) : '';
                f('adj-advance').max = Number(adj.advanceOpen).toFixed(2);
                f('adj-advance').disabled = adj.advanceOpen <= 0 && adj.advance <= 0;
                f('adj-advance-help').textContent = adj.advanceOpen > 0 ? 'Open advance: ' + fmt(adj.advanceOpen) : 'No open advance';
                f('adj-note').value = adj.note || '';
                preview();
                bootstrap.Modal.getOrCreateInstance(adjModalEl).show();
            });
        });
        ['adj-basic', 'adj-bonus', 'adj-deduction', 'adj-advance'].forEach(function (id) { f(id).addEventListener('input', preview); });
    });
    </script>
@endsection
