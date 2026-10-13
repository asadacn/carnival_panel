@extends('layouts.app')

@section('title')
    Due Bills Management
@endsection

@section('css')
<style>
    .bills-container { padding: 2rem 0; }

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

    .header-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin-left: auto;
    }

    .metric-card {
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
    }
    .metric-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 14px 26px -8px rgba(0,0,0,.14);
        border-color: var(--metric-accent, #6366f1);
    }
    .metric-card::after {
        content: '';
        position: absolute;
        top: -30%;
        right: -20%;
        width: 120px;
        height: 120px;
        border-radius: 50%;
        background: var(--metric-soft, rgba(99,102,241,.06));
        filter: blur(12px);
        pointer-events: none;
    }

    .metric-content {
        flex: 1;
        min-width: 0;
        position: relative;
        z-index: 1;
    }

    .metric-content h6 {
        font-weight: 700;
        font-size: 0.73rem;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        opacity: 0.96;
        margin-bottom: 0.45rem;
    }
    .metric-content h3 {
        font-weight: 800;
        font-size: 1.45rem;
        line-height: 1.2;
        margin: 0;
        color: #111827;
        white-space: nowrap;
    }
    .metric-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: var(--metric-soft, rgba(99,102,241,.08));
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--metric-accent, #6366f1);
        position: relative;
        z-index: 1;
        flex-shrink: 0;
    }

    .btn-create {
        background: linear-gradient(135deg, #3b82f6, #2563eb);
        color: white;
        padding: 0.6rem 1.2rem;
        border-radius: 8px;
        border: none;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s ease;
        box-shadow: 0 4px 6px -1px rgba(59, 130, 246, 0.3);
        display: flex;
        align-items: center;
        gap: 0.5rem;
        text-decoration: none;
    }
    .btn-create:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 15px -3px rgba(59, 130, 246, 0.4);
        color: white;
    }

    .bills-table-wrapper {
        background: white;
        border-radius: 1rem;
        padding: 1.5rem;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
    }

    /* DataTable Stylings */
    table.dataTable { border-collapse: collapse !important; border-spacing: 0 !important; }
    .bills-table thead { background: #f8fafc; border-radius: 8px; }
    .bills-table thead th {
        padding: 1rem 1.25rem !important;
        font-weight: 600;
        color: #64748b;
        border-bottom: 2px solid #e2e8f0 !important;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .bills-table tbody tr { border-bottom: 1px solid #f1f5f9; transition: all 0.2s ease; }
    .bills-table tbody tr:hover { background-color: #f8fafc; }
    .bills-table td { padding: 1rem 1.25rem; color: #334155; font-size: 0.95rem; vertical-align: middle; }

    /* Status Badges */
    .badge {
        padding: 0.45rem 0.8rem;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0.3px;
    }
    .bg-success { background: #dcfce7 !important; color: #166534 !important; }
    .bg-warning { background: #fef9c3 !important; color: #854d0e !important; }
    .bg-danger { background: #fee2e2 !important; color: #991b1b !important; }
    .bg-secondary { background: #f1f5f9 !important; color: #475569 !important; }

    /* Action Buttons */
    .dt-action-btns {
        display: flex;
        gap: 0.4rem;
        flex-wrap: wrap;
    }
    .action-btn {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .btn-view { background: #eff6ff; color: #3b82f6; }
    .btn-view:hover { background: #dbeafe; color: #2563eb; }

    .btn-edit { background: #fffbeb; color: #d97706; }
    .btn-edit:hover { background: #fef3c7; color: #b45309; }

    .btn-delete { background: #fef2f2; color: #ef4444; }
    .btn-delete:hover { background: #fee2e2; color: #dc2626; }
    .btn-reminder { background: #fff7ed; color: #ea580c; }
    .btn-reminder:hover { background: #ffedd5; color: #c2410c; }
    .bulk-actions {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1rem;
        padding: 0.75rem 1rem;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        border-radius: 8px;
    }
    .bulk-actions .selection-count { color: #9a3412; font-weight: 600; }
    .client-info-cell {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 4px 0;
}

.client-avatar {
    flex-shrink: 0;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 14px;
}

.client-info-body {
    min-width: 0; /* allows text truncation to work */
}

.client-name-row {
    display: flex;
    align-items: center;
    gap: 6px;
}

.client-main-name {
    font-weight: 600;
    font-size: 14px;
    color: #111827;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 160px;
}

.status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    flex-shrink: 0;
}
.status-dot-active { background: #22c55e; }
.status-dot-inactive { background: #ef4444; }

.client-meta-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 2px;
    flex-wrap: wrap;
}

.client-meta-item {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    color: #6b7280;
    text-decoration: none;
}

.client-phone:hover {
    color: #2563eb;
    text-decoration: underline;
}

.client-meta-item i,
.client-address i {
    font-size: 11px;
    color: #9ca3af;
    width: 12px;
}

.client-address {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-top: 2px;
    font-size: 12px;
    color: #6b7280;
}
</style>
@endsection

@section('content')
<div class="container-fluid py-4">
    <div class="bills-container">

        <div class="page-header">
            <h1 class="page-title">
                <i data-lucide="receipt" style="width:24px; height:24px; color:#3b82f6;"></i>
                Bills
            </h1>
            <div class="header-actions">
                <a href="{{ route('due-bills.report') }}" class="btn btn-outline-primary d-flex align-items-center gap-2" style="border-radius: 8px; font-weight: 600; text-decoration: none; padding: 0.45rem 0.9rem;">
                    <i data-lucide="bar-chart-3" style="width:16px;height:16px;"></i> Report
                </a>
                <a href="{{ route('due-bills.create') }}" class="btn-create" style="padding: 0.45rem 0.9rem;">
                    <i data-lucide="plus" style="width:16px;height:16px;"></i> Create
                </a>
            </div>
        </div>

        <div class="filter-card mb-4">
            <form id="management-filter-form" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold">Client</label>
                    <select id="filter_client_id" class="form-select">
                        <option value="">All Clients</option>
                        @foreach($clients as $client)
                            <option value="{{ $client->id }}" {{ request('client_id') == $client->id ? 'selected' : '' }}>{{ $client->name }} ({{ $client->username }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Status</label>
                    <select id="filter_status" class="form-select">
                        <option value="">All Statuses</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status }}" {{ request('status') == $status ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Month</label>
                    <select id="filter_month" class="form-select">
                        <option value="">All Months</option>
                        @foreach($months as $num => $name)
                            <option value="{{ $num }}" {{ request('month') == $num ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Year</label>
                    <select id="filter_year" class="form-select">
                        <option value="">All Years</option>
                        @foreach($years as $year)
                            <option value="{{ $year }}" {{ request('year') == $year ? 'selected' : '' }}>{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="button" id="btn-apply-filters" class="btn btn-primary w-100" style="border-radius: 8px; font-weight: 600; padding: 0.6rem;">
                        <i data-lucide="search" style="width:18px;height:18px;margin-right:5px;"></i> Filter
                    </button>
                    <button type="button" id="btn-reset-filters" class="btn btn-light w-100" style="border-radius: 8px; padding: 0.6rem;">
                        <i data-lucide="refresh-cw" style="width:18px;height:18px;"></i> Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Dashboard Metrics Row -->
        <div class="row g-4 mb-4">
            <div class="col-sm-6 col-xl-3">
                <a href="{{ route('due-bills.index') }}" class="text-decoration-none">
                    <div class="metric-card" style="--metric-accent:#8b5cf6; --metric-soft:rgba(139,92,246,.10);">
                        <div class="metric-content">
                            <h6>Total Due</h6>
                            <h3>৳ {{ number_format($totalDue, 0) }}</h3>
                        </div>
                        <div class="metric-icon">
                            <i data-lucide="wallet" style="width:24px; height:24px;"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-sm-6 col-xl-3">
                <a href="{{ route('due-bills.index', ['status' => 'unpaid']) }}" class="text-decoration-none">
                    <div class="metric-card" style="--metric-accent:#f59e0b; --metric-soft:rgba(245,158,11,.10);">
                        <div class="metric-content">
                            <h6>Unpaid Bills</h6>
                            <h3>{{ $unpaidCount }}</h3>
                        </div>
                        <div class="metric-icon">
                            <i data-lucide="file-warning" style="width:24px; height:24px;"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-sm-6 col-xl-3">
                <a href="{{ route('due-bills.index', ['status' => 'overdue']) }}" class="text-decoration-none">
                    <div class="metric-card" style="--metric-accent:#f43f5e; --metric-soft:rgba(244,63,94,.10);">
                        <div class="metric-content">
                            <h6>Overdue Bills</h6>
                            <h3>{{ $overdueCount }}</h3>
                        </div>
                        <div class="metric-icon">
                            <i data-lucide="alert-circle" style="width:24px; height:24px;"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-sm-6 col-xl-3">
                <a href="{{ route('due-bills.index', ['status' => 'paid']) }}" class="text-decoration-none">
                    <div class="metric-card" style="--metric-accent:#10b981; --metric-soft:rgba(16,185,129,.10);">
                        <div class="metric-content">
                            <h6>Paid This Month</h6>
                            <h3>৳ {{ number_format($paidThisMonth, 0) }}</h3>
                        </div>
                        <div class="metric-icon">
                            <i data-lucide="check-circle" style="width:24px; height:24px;"></i>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <div class="bills-table-wrapper">
            <div class="bulk-actions" id="bulk-actions" style="display:none;">
                <span class="selection-count"><span id="selected-count">0</span> client selected</span>
                <button type="button" class="btn btn-sm btn-warning" onclick="sendBulkReminders()">
                    <i data-lucide="bell-ring" style="width:16px;height:16px;"></i> Send Reminder to Selected
                </button>
                <button type="button" class="btn btn-sm btn-light" onclick="clearBillSelection()">Clear</button>
            </div>
            <div class="table-responsive">
                <table class="table bills-table" id="bills-table" width="100%">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="select-all-bills" title="Select all visible unpaid bills"></th>
                            <th>#</th>
                            <th>Client</th>
                            <th>Customer ID</th>
                            <th>Month/Year</th>
                            <th>Amount</th>
                            <th>Paid</th>
                            <th>Remaining</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>

    </div>
</div>
@endsection

@section('scripts')
<script src="https://unpkg.com/lucide@latest"></script>
<script>
    $(document).ready(function() {
        lucide.createIcons();

        $('#select-all-bills').on('change', function() {
            $('.bill-checkbox').prop('checked', this.checked);
            updateBillSelection();
        });

        var table = $('#bills-table').DataTable({
            processing: true,
            serverSide: true,
            responsive: true,
            order: [],
            ajax: {
                url: "{{ route('due-bills.index') }}",
                data: function(d) {
                    d.client_id = $('#filter_client_id').val();
                    d.status = $('#filter_status').val();
                    d.month = $('#filter_month').val();
                    d.year = $('#filter_year').val();
                }
            },
            language: {
                search: "",
                searchPlaceholder: "Search bills..."
            },
            columns: [
                { data: null, name: 'selection', orderable: false, searchable: false, render: function(data, type, row) {
                    return row.status !== 'paid'
                        ? `<input type="checkbox" class="bill-checkbox" value="${row.id}" onchange="updateBillSelection()">`
                        : '';
                }},
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'client_name', name: 'client_name', render: function(data, type, row) {
                    return `<div class="fw-bold text-dark">${data}</div>`;
                }},
                { data: 'customer_id', name: 'customer_id', render: function(data, type, row) {
                    if (data && data !== '-') {
                        return `<div class="text-secondary small fw-bold d-flex align-items-center gap-1" style="cursor:pointer; transition: color 0.1s;" onmouseover="this.style.color='#3b82f6'" onmouseout="this.style.color=''" onclick="copyToClipboard('${data}')" title="Copy ID">
                                    ${data} <i data-lucide="copy" style="width:12px;height:12px;opacity:0.6;"></i>
                                </div>`;
                    }
                    return `<div class="text-secondary small fw-bold">${data}</div>`;
                }},
                { data: 'month_year', name: 'month_year', searchable: false },
                { data: 'amount', name: 'amount', render: function(data) { return `৳ ${data}`; } },
                { data: 'paid_amount', name: 'paid_amount', searchable: false, render: function(data) { return `৳ ${data}`; } },
                { data: 'remaining', name: 'remaining', searchable: false, render: function(data) {
                    return `<span class="fw-bold ${data > 0 ? 'text-danger' : 'text-success'}">৳ ${data}</span>`;
                }},
                { data: 'status_badge', name: 'status', orderable: false, searchable: false },
                { data: 'action', name: 'action', orderable: false, searchable: false, render: function(data, type, row) {
                    return `
                        <div class="dt-action-btns">
                            <a href="/due-bills/${row.id}/invoice" class="action-btn" title="Print Invoice" style="background:#eff6ff;color:#2563eb;"><i data-lucide="printer" style="width:16px;height:16px;"></i></a>
                            <button class="action-btn btn-view" onclick="viewBill(${row.id})" title="View Details"><i data-lucide="eye" style="width:16px;height:16px;"></i></button>
                            ${Number(row.remaining) > 0 ? `<button class="action-btn" onclick="payBill(${row.id}, ${row.auto_push_paid_invoice ? 'true' : 'false'}, '${row.month_year}', '${row.amount}')" title="Pay Now" style="background:#10b981;color:white;"><i data-lucide="banknote" style="width:16px;height:16px;"></i></button>` : ''}
                            ${row.status !== 'paid' ? `<button class="action-btn btn-reminder" onclick="sendReminder(${row.id}, this)" title="Send SMS Reminder"><i data-lucide="bell-ring" style="width:16px;height:16px;"></i></button>` : ''}
                            <button class="action-btn btn-edit" onclick="editBill(${row.id})" title="Edit"><i data-lucide="edit-2" style="width:16px;height:16px;"></i></button>
                            <button class="action-btn btn-delete" onclick="deleteBill(${row.id})" title="Delete"><i data-lucide="trash-2" style="width:16px;height:16px;"></i></button>
                        </div>
                    `;
                }}
            ],
            drawCallback: function() {
                // Re-initialize lucide icons for elements created by datatable
                lucide.createIcons();
            }
        });

        // Add some Bootstrap styling classes to Datatable wrapper elements
        $('.dataTables_filter input').addClass('form-control').css({'border-radius': '6px', 'padding': '0.5rem'});
        $('.dataTables_length select').addClass('form-select').css('border-radius', '6px');

        $('#btn-apply-filters').on('click', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filters').on('click', function() {
            $('#filter_client_id').val('');
            $('#filter_status').val('');
            $('#filter_month').val('');
            $('#filter_year').val('');
            table.ajax.reload();
        });
    });

    function updateBillSelection() {
        var selectedCount = $('.bill-checkbox:checked').length;
        $('#selected-count').text(selectedCount);
        $('#bulk-actions').toggle(selectedCount > 0);

        var totalVisible = $('.bill-checkbox').length;
        $('#select-all-bills').prop('checked', totalVisible > 0 && selectedCount === totalVisible);
    }

    function clearBillSelection() {
        $('.bill-checkbox, #select-all-bills').prop('checked', false);
        updateBillSelection();
    }

    function sendBulkReminders() {
        var billIds = $('.bill-checkbox:checked').map(function() {
            return this.value;
        }).get();

        if (!billIds.length) return;

        Swal.fire({
            title: 'Send reminders?',
            text: 'SMS reminders will be sent to ' + billIds.length + ' selected client(s).',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#ea580c',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Send All Reminders'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            var button = $('#bulk-actions button.btn-warning');
            button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Sending...');

            $.ajax({
                url: "{{ route('due-bills.send-bulk-reminders') }}",
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    bill_ids: billIds
                },
                success: function(response) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Reminders processed',
                        text: response.message,
                        confirmButtonColor: '#ea580c'
                    });
                    clearBillSelection();
                },
                error: function(xhr) {
                    var response = xhr.responseJSON || {};
                    Swal.fire({
                        icon: 'warning',
                        title: 'No reminders sent',
                        text: response.message || 'The selected clients could not be reminded.',
                        confirmButtonColor: '#ea580c'
                    });
                },
                complete: function() {
                    button.prop('disabled', false).html('<i data-lucide="bell-ring" style="width:16px;height:16px;"></i> Send Reminder to Selected');
                    lucide.createIcons();
                }
            });
        });
    }

    function copyToClipboard(text) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(function() {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Copied to clipboard!',
                        showConfirmButton: false,
                        timer: 1500,
                        background: '#10b981',
                        color: 'white',
                        iconColor: 'white'
                    });
                }
            });
        } else {
            // Fallback
            var textArea = document.createElement("textarea");
            textArea.value = text;
            document.body.appendChild(textArea);
            textArea.select();
            document.execCommand("Copy");
            textArea.remove();
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'Copied to clipboard!',
                    showConfirmButton: false,
                    timer: 1500,
                    background: '#10b981',
                    color: 'white',
                    iconColor: 'white'
                });
            }
        }
    }

    function viewBill(billId) {
        window.location.href = "{{ route('due-bills.show', ':id') }}".replace(':id', billId);
    }

    function payBill(billId, autoPushInvoice, billMonth, billAmount) {
        Swal.fire({
            title: 'Mark as Paid?',
            text: autoPushInvoice
                ? 'Are you sure you want to mark this bill as fully paid? The printable invoice will open automatically.'
                : `Mark ${billMonth} (৳ ${billAmount}) as paid? Printing is disabled, so the invoice will not open automatically.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#10b981',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Yes, Pay Now!'
        }).then((result) => {
            if (result.isConfirmed) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = "{{ route('due-bills.mark-paid', ':id') }}".replace(':id', billId);
                const csrfInput = document.createElement('input');
                csrfInput.type = 'hidden';
                csrfInput.name = '_token';
                csrfInput.value = '{{ csrf_token() }}';
                form.appendChild(csrfInput);
                document.body.appendChild(form);
                form.submit();
            }
        });
    }

    @if(session('paid_bill_success'))
    const paidBillDetails = @json(session('paid_bill_success'));
    Swal.fire({
        title: 'Bill marked as paid',
        text: `Client: ${paidBillDetails.client}\nBill: ${paidBillDetails.month}\nAmount: ${paidBillDetails.amount}\nPrinting is disabled; open the invoice manually if needed.`,
        icon: 'success',
        confirmButtonColor: '#10b981'
    });
    @endif

    function editBill(billId) {
        window.location.href = "{{ route('due-bills.edit', ':id') }}".replace(':id', billId);
    }

    function sendReminder(billId, button) {
        Swal.fire({
            title: 'Send SMS reminder?',
            text: 'A payment reminder will be sent to the client.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#ea580c',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Send Reminder'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            var originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

            $.ajax({
                url: "{{ route('due-bills.send-reminder', ':id') }}".replace(':id', billId),
                type: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function() {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Reminder sent successfully',
                        showConfirmButton: false,
                        timer: 2200
                    });
                },
                error: function(xhr) {
                    var message = xhr.responseJSON && xhr.responseJSON.message
                        ? xhr.responseJSON.message
                        : 'Reminder could not be sent.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Unable to send reminder',
                        text: message,
                        confirmButtonColor: '#ea580c'
                    });
                },
                complete: function() {
                    button.disabled = false;
                    button.innerHTML = originalHtml;
                    lucide.createIcons();
                }
            });
        });
    }

    function deleteBill(billId) {
        Swal.fire({
            title: 'Delete this bill?',
            text: 'You will not be able to recover this record!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: "{{ route('due-bills.destroy', ':id') }}".replace(':id', billId),
                    type: 'DELETE',
                    data: {
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        Swal.fire({
                            title: 'Deleted!',
                            text: 'The bill has been deleted.',
                            icon: 'success',
                            confirmButtonColor: '#10b981'
                        }).then(() => {
                            $('#bills-table').DataTable().ajax.reload(null, false);
                        });
                    },
                    error: function(xhr) {
                        Swal.fire({
                            title: 'Error!',
                            text: 'Something went wrong.',
                            icon: 'error',
                            confirmButtonColor: '#ef4444'
                        });
                    }
                });
            }
        });
    }
</script>
@endsection
