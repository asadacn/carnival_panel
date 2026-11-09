{{-- "Give advance" dialog. Pass $fixedEmployee (employee page) or $employees (advances page). --}}
@php $fixedEmployee = $fixedEmployee ?? null; @endphp
<div class="modal fade hr-modal" id="hr-advance-modal" tabindex="-1" aria-labelledby="hr-advance-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form method="POST" action="{{ route('salary-advances.store') }}" class="modal-content" data-once>
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="hr-advance-title"><i class="fas fa-hand-holding-usd text-warning me-2"></i>Give advance{{ $fixedEmployee ? ' to ' . $fixedEmployee->name : '' }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if($fixedEmployee)
                    <input type="hidden" name="employee_id" value="{{ $fixedEmployee->id }}">
                @else
                    <div class="mb-3">
                        <label class="form-label" for="adv-employee">Employee</label>
                        <select id="adv-employee" name="employee_id" class="form-select" required>
                            <option value="">Choose…</option>
                            @foreach($employees as $e)
                                <option value="{{ $e->id }}" {{ (string) old('employee_id') === (string) $e->id ? 'selected' : '' }}>{{ $e->name }} · {{ $e->designation }} ({{ number_format($e->monthly_salary, 0) }}/mo)</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label" for="adv-amount">Amount (৳)</label>
                        <input type="number" id="adv-amount" name="amount" class="form-control" min="0.01" step="0.01" required inputmode="decimal" value="{{ old('amount') }}">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="adv-installment">Cut per month (৳)</label>
                        <input type="number" id="adv-installment" name="installment" class="form-control" min="0.01" step="0.01" inputmode="decimal" placeholder="All next month" value="{{ old('installment') }}">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="adv-date">Given on</label>
                        <input type="date" id="adv-date" name="given_on" class="form-control" required value="{{ old('given_on', $today) }}">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="adv-method">Paid by</label>
                        <select id="adv-method" name="method" class="form-select" required>
                            @foreach(\App\Models\Employee::PAYMENT_METHODS as $k => $l)
                                <option value="{{ $k }}" {{ old('method', optional($fixedEmployee)->payment_method ?? 'cash') === $k ? 'selected' : '' }}>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="adv-reason">Reason <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" id="adv-reason" name="reason" class="form-control" maxlength="255" value="{{ old('reason') }}" placeholder="e.g. medical, Eid">
                    </div>
                </div>
                <p class="hr-sub mt-3 mb-0"><i class="fas fa-info-circle me-1"></i>Leave “Cut per month” empty to take it all back from the next salary.
                    It is also added to Daily Expenses (Salary &amp; Wages).</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning fw-semibold"><i class="fas fa-check me-1"></i>Give advance</button>
            </div>
        </form>
    </div>
</div>
