{{-- "New bill" dialog on the client profile. Posts to due-bills.store as JSON (DueBillService::createBill:
     one bill per month, advance is used on it right away). Needs $client, $billing. --}}
@php
    $defaultAmount = $billing['package_price'];
    // The month to suggest: this month, or the next month when this month is already billed.
    $suggest = $billing['current_bill'] ? now()->startOfMonth()->addMonth() : now()->startOfMonth();
    $billedPeriods = $billing['bills']->map(function ($b) { return sprintf('%04d-%02d', $b->year, $b->month); })->values();
@endphp
<div class="modal fade" id="cpNewBillModal" tabindex="-1" aria-labelledby="cpNewBillTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content cp-modal" id="cpNewBillForm" novalidate autocomplete="off"
              data-billed='@json($billedPeriods)' data-store-url="{{ route('due-bills.store') }}">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="cpNewBillTitle"><i class="fas fa-file-invoice text-primary me-1"></i> New bill</h5>
                    <div class="small text-muted">{{ $client->name }} · {{ $client->username }}</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="client_id" value="{{ $client->id }}">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="cpNbPeriod">Month</label>
                        <input type="month" class="form-control" id="cpNbPeriod" value="{{ $suggest->format('Y-m') }}" required>
                        <div class="form-text text-danger d-none" id="cpNbExists">This month is already billed.</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="cpNbAmount">Amount ({{ $billing['currency'] }})</label>
                        <input type="number" class="form-control fw-bold" id="cpNbAmount" name="amount" min="0.01" step="0.01"
                               inputmode="decimal" value="{{ $defaultAmount !== null ? $defaultAmount : '' }}" required>
                        <div class="form-text">
                            @if($defaultAmount !== null)
                                {{ $client->package }} package price
                            @else
                                No price found for the package — type the amount
                            @endif
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="cpNbBillDate">Bill date</label>
                        <input type="date" class="form-control" id="cpNbBillDate" name="bill_date" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="cpNbDueDate">Due date</label>
                        <input type="date" class="form-control" id="cpNbDueDate" name="due_date" value="{{ now()->addDays(7)->toDateString() }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold" for="cpNbNotes">Note <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="cpNbNotes" name="notes" maxlength="1000">
                    </div>
                </div>
                @if($billing['advance'] > 0)
                    <div class="cp-notice mt-3 mb-0">
                        <i class="fas fa-piggy-bank"></i>
                        <div>This client has {{ $billing['currency'] }}{{ number_format($billing['advance'], 2) }} advance — it will pay this bill automatically.</div>
                    </div>
                @endif
                <div class="form-check form-switch mt-3 mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="cpNbSms" checked>
                    <label class="form-check-label" for="cpNbSms">Send bill SMS to {{ $client->contact ?: 'the client' }}</label>
                </div>
                <div class="alert alert-danger py-2 px-3 mt-3 mb-0 d-none" id="cpNbError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="cpNbSubmit"><i class="fas fa-check"></i> Create bill</button>
            </div>
        </form>
    </div>
</div>
