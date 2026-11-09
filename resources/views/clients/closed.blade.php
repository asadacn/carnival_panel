@extends('layouts.app')
@section('title')
    Cable Return Management
@endsection
@section('css')
    {{-- shared with /clients: search + filter hub, table, cards on narrow screens, floating selection bar --}}
    @include('clients.partials.list_styles')
@endsection
@section('content')
    <section class="section">
        <div class="section-header">
            <div class="d-flex align-items-center justify-content-between flex-wrap w-100">
                <div>
                    <h1 class="page-title-heading">
                        <span class="page-title-icon"><i class="fas fa-network-wired"></i></span>
                        Cable Return Management
                    </h1>
                    <p class="page-subtitle">Closed accounts: what still has to come back, what money is held, and who to chase.</p>
                </div>
                <div class="section-header-breadcrumb d-flex align-items-center gap-2">
                    <a href="{{ route('clients.index') }}" class="btn btn-back">
                        <i class="fas fa-arrow-left"></i><span>Back to Clients</span>
                    </a>
                    <button type="button" class="btn btn-refresh" id="btn-refresh-page" title="Refresh">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
            </div>
        </div>

        @include('stisla-templates::common.errors')

        <div class="section-body">
            @php
                $pct = function ($done, $todo) {
                    $all = $done + $todo;
                    return $all > 0 ? (int) round($done / $all * 100) : 0;
                };
                $money = function ($v) {
                    return fmod($v, 1) == 0 ? number_format($v, 0) : number_format($v, 2);
                };
            @endphp

            {{-- The cards are live (they follow every change on this page) and each one is a filter: click it. --}}
            <div class="kpi-band" id="closed-kpis">
                <div class="db-kpi-card" data-kpi-focus="" style="--kpi-accent:#4f46e5; --kpi-soft:rgba(79,70,229,.12);" title="Show everyone on the closed list">
                    <div class="db-kpi-icon" style="background: var(--kpi-soft); color: var(--kpi-accent);"><i class="fas fa-user-slash"></i></div>
                    <div class="db-kpi-body">
                        <span class="db-kpi-label">Closed accounts</span>
                        <span class="db-kpi-value" data-stat="total">{{ $stats['total'] }}</span>
                        <span class="cx-kpi-sub">on the closed list</span>
                    </div>
                </div>

                <div class="db-kpi-card" data-kpi-focus="cable_pending" style="--kpi-accent:#2563eb; --kpi-soft:rgba(37,99,235,.12);" title="Show clients whose cable is still out">
                    <div class="db-kpi-icon" style="background: var(--kpi-soft); color: var(--kpi-accent);"><i class="fas fa-plug"></i></div>
                    <div class="db-kpi-body">
                        <span class="db-kpi-label">Cable collected</span>
                        <span class="db-kpi-value"><span data-stat="cable_returned">{{ $stats['cable_returned'] }}</span><small>/<span data-stat="cable_expected">{{ $stats['cable_returned'] + $stats['cable_pending'] }}</span></small></span>
                        <span class="cx-kpi-bar"><span data-bar="cable" style="width: {{ $pct($stats['cable_returned'], $stats['cable_pending']) }}%"></span></span>
                        <span class="cx-kpi-sub"><span data-stat="cable_pending">{{ $stats['cable_pending'] }}</span> still out</span>
                    </div>
                </div>

                <div class="db-kpi-card" data-kpi-focus="onu_pending" style="--kpi-accent:#8b5cf6; --kpi-soft:rgba(139,92,246,.12);" title="Show clients whose ONU is still out">
                    <div class="db-kpi-icon" style="background: var(--kpi-soft); color: var(--kpi-accent);"><i class="fas fa-server"></i></div>
                    <div class="db-kpi-body">
                        <span class="db-kpi-label">ONU collected</span>
                        <span class="db-kpi-value"><span data-stat="onu_returned">{{ $stats['onu_returned'] }}</span><small>/<span data-stat="onu_expected">{{ $stats['onu_returned'] + $stats['onu_pending'] }}</span></small></span>
                        <span class="cx-kpi-bar"><span data-bar="onu" style="width: {{ $pct($stats['onu_returned'], $stats['onu_pending']) }}%"></span></span>
                        <span class="cx-kpi-sub"><span data-stat="onu_pending">{{ $stats['onu_pending'] }}</span> still out</span>
                    </div>
                </div>

                <div class="db-kpi-card" data-kpi-focus="overdue" style="--kpi-accent:#ef4444; --kpi-soft:rgba(239,68,68,.12);" title="Closed {{ $overdueAfterDays }} days ago or longer and something is still out">
                    <div class="db-kpi-icon" style="background: var(--kpi-soft); color: var(--kpi-accent);"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="db-kpi-body">
                        <span class="db-kpi-label">Overdue</span>
                        <span class="db-kpi-value" data-stat="overdue">{{ $stats['overdue'] }}</span>
                        <span class="cx-kpi-sub">closed {{ $overdueAfterDays }}+ days, still out</span>
                    </div>
                </div>

                <div class="db-kpi-card" data-kpi-focus="money" style="--kpi-accent:#0891b2; --kpi-soft:rgba(8,145,178,.12);" title="Show clients we hold a deposit or advance for">
                    <div class="db-kpi-icon" style="background: var(--kpi-soft); color: var(--kpi-accent);"><i class="fas fa-piggy-bank"></i></div>
                    <div class="db-kpi-body">
                        <span class="db-kpi-label">Money held</span>
                        <span class="db-kpi-value">৳<span data-stat="money_total">{{ $money($stats['deposit_sum'] + $stats['advance_sum']) }}</span></span>
                        <span class="cx-kpi-sub">deposit ৳<span data-stat="deposit_sum">{{ $money($stats['deposit_sum']) }}</span> · advance ৳<span data-stat="advance_sum">{{ $money($stats['advance_sum']) }}</span></span>
                    </div>
                </div>
            </div>

            {{-- Search + sort + filter chips (same behaviour as /clients; the counts are live) --}}
            <div class="card cl-hub shadow-sm mb-3" id="cl-hub">
                <div class="card-body p-3">
                    <div class="cl-toolbar">
                        <div class="cl-search">
                            <i class="fas fa-search cl-search-icon"></i>
                            <input type="search" id="custom-closed-search" class="form-control"
                                   placeholder="Search name, customer ID, phone, address…"
                                   autocomplete="off" spellcheck="false" inputmode="search" aria-label="Search closed clients">
                            <button type="button" class="cl-search-clear d-none" id="clear-search-btn" title="Clear search (Esc)" aria-label="Clear search">
                                <i class="fas fa-times-circle"></i>
                            </button>
                            <kbd class="cl-kbd d-none d-md-inline" title="Press / to search">/</kbd>
                        </div>

                        <div class="cl-sort">
                            <label for="cl-sort-select" class="visually-hidden">Sort closed clients by</label>
                            <i class="fas fa-sort-amount-down"></i>
                            <select id="cl-sort-select" class="form-select">
                                <option value="recent">Recently closed first</option>
                                <option value="oldest">Longest closed first</option>
                                <option value="name">Name A → Z</option>
                                <option value="money">Most money held first</option>
                                <option value="custom" hidden>Sorted by column</option>
                            </select>
                        </div>
                    </div>

                    <div class="cl-chips" id="quick-filter-chips">
                        <div class="cl-chip-group">
                            <button type="button" class="chip-btn chip-btn-all active" data-filter-type="all">All closed</button>
                        </div>

                        <div class="cl-chip-group">
                            <span class="cl-chip-label">To collect</span>
                            <button type="button" class="chip-btn" data-filter-type="focus" data-filter-value="cable_pending">
                                <i class="fas fa-plug text-primary"></i> Cable pending <span class="cl-count" data-count="cable_pending">{{ $stats['cable_pending'] }}</span>
                            </button>
                            <button type="button" class="chip-btn" data-filter-type="focus" data-filter-value="onu_pending">
                                <i class="fas fa-server" style="color:#8b5cf6;"></i> ONU pending <span class="cl-count" data-count="onu_pending">{{ $stats['onu_pending'] }}</span>
                            </button>
                            <button type="button" class="chip-btn" data-filter-type="focus" data-filter-value="both_pending">
                                <i class="fas fa-bolt text-warning"></i> Both pending <span class="cl-count" data-count="both_pending">{{ $stats['both_pending'] }}</span>
                            </button>
                            <button type="button" class="chip-btn" data-filter-type="focus" data-filter-value="overdue">
                                <i class="fas fa-exclamation-triangle text-danger"></i> Overdue <span class="cl-count" data-count="overdue">{{ $stats['overdue'] }}</span>
                            </button>
                            <button type="button" class="chip-btn" data-filter-type="focus" data-filter-value="nothing_pending">
                                <i class="fas fa-check-double text-success"></i> Nothing pending <span class="cl-count" data-count="nothing_pending">{{ $stats['nothing_pending'] }}</span>
                            </button>
                        </div>

                        <div class="cl-chip-group">
                            <span class="cl-chip-label">Money</span>
                            <button type="button" class="chip-btn" data-filter-type="focus" data-filter-value="money">
                                <i class="fas fa-piggy-bank text-info"></i> Deposit / advance held <span class="cl-count" data-count="money_clients">{{ $stats['money_clients'] }}</span>
                            </button>
                        </div>

                        @if($ispOptions->count() > 1)
                            <div class="cl-chip-group">
                                <span class="cl-chip-label">ISP</span>
                                @foreach($ispOptions as $ispCode)
                                    <button type="button" class="chip-btn" data-filter-type="isp" data-filter-value="{{ strtolower($ispCode) }}">
                                        <i class="fas {{ strtolower($ispCode) === 'bijoy' ? 'fa-broadcast-tower text-info' : 'fa-wifi text-primary' }}"></i> {{ ucfirst($ispCode) }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="cl-summary" id="cl-summary" aria-live="polite">
                        <span class="cl-summary-count" id="cl-summary-count">Loading…</span>
                        <span id="cl-summary-tokens"></span>
                        <button type="button" class="cl-clear-all js-clear-all d-none" id="reset-filters-btn">
                            <i class="fas fa-undo me-1"></i> Clear search &amp; filters
                        </button>
                    </div>
                </div>
            </div>

            <div class="card cl-table-card shadow-sm border-0" id="closed-card">
                <div class="cl-loadbar" aria-hidden="true"></div>
                <div class="card-body">
                    <div class="table-responsive cl-table-wrap">
                        <table class="table cl-table cx-table w-100" id="closed-clients">
                            <thead>
                                <tr>
                                    <th class="c-select"><input type="checkbox" id="cl-select-all" class="form-check-input" aria-label="Select all clients on this page" title="Select all on this page"></th>
                                    <th class="c-client">Client</th>
                                    <th class="c-contact">Contact</th>
                                    <th class="c-cable"><i class="fas fa-plug"></i> Cable</th>
                                    <th class="c-onu"><i class="fas fa-server"></i> ONU</th>
                                    <th class="c-money" title="Money held for this client: security deposit (জামানত) and advance (অগ্রিম)"><i class="fas fa-piggy-bank"></i> Deposit / Advance</th>
                                    <th class="c-closed">Closed</th>
                                    <th class="c-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {{-- DataTables fills this in (cells: clients/partials/closed_row/* and clients/partials/row/*) --}}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Floating bar: bulk actions stay in reach however far down the list you are --}}
            <div class="cl-selbar" id="cl-selection-bar" role="region" aria-label="Selected closed clients" aria-hidden="true">
                <div class="cl-selbar-count"><i class="fas fa-check-circle"></i><span id="cl-sel-count">0</span> <span class="cl-sel-word">selected</span></div>
                <div class="cl-selbar-actions">
                    <button type="button" id="cl-bulk-cable" class="cl-selbtn cx-selbtn-cable" tabindex="-1" title="Mark the cable of the selected clients as returned">
                        <i class="fas fa-plug"></i> <span class="cx-long">Cable returned</span><span class="cx-short">Cable</span>
                    </button>
                    <button type="button" id="cl-bulk-onu" class="cl-selbtn cx-selbtn-onu" tabindex="-1" title="Mark the ONU of the selected clients as returned">
                        <i class="fas fa-server"></i> <span class="cx-long">ONU returned</span><span class="cx-short">ONU</span>
                    </button>
                    <button type="button" id="cl-bulk-restore" class="cl-selbtn cx-selbtn-restore" tabindex="-1" title="Take the selected clients off the closed list">
                        <i class="fas fa-user-check"></i> <span class="cx-long">Restore</span><span class="cx-short">Restore</span>
                    </button>
                    <button type="button" id="cl-sel-clear" class="cl-selbar-clear" tabindex="-1" title="Clear the selection" aria-label="Clear the selection"><i class="fas fa-times d-md-none"></i><span class="d-none d-md-inline">Clear</span></button>
                </div>
            </div>
        </div>
    </section>

    <div class="modal fade" id="cableReturnModal" tabindex="-1" aria-labelledby="cableReturnModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content pro-modal">
                <div class="pro-modal-header pro-modal-header-info">
                    <div class="pro-modal-icon"><i class="fas fa-plug"></i></div>
                    <div>
                        <h5 class="pro-modal-title">Manage Cable Return</h5>
                        <p class="pro-modal-sub">Update return status, date and reason for this client.</p>
                    </div>
                    <button type="button" class="pro-modal-close" data-bs-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>
                <form id="cable_return_form">
                    <div class="pro-modal-body">
                        <input type="hidden" id="cable_client_id">
                        <div class="pro-form-group">
                            <label class="pro-form-label">Client Name</label>
                            <input type="text" id="cable_client_name" class="pro-form-control" readonly>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="pro-form-group">
                                    <label class="pro-form-label">Cable Returned</label>
                                    <select id="cable_returned" class="pro-form-control">
                                        <option value="1">Yes — Returned</option>
                                        <option value="0">No — Not Returned</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="pro-form-group">
                                    <label class="pro-form-label">Return Date</label>
                                    <input type="date" id="cable_returned_at" class="pro-form-control">
                                </div>
                            </div>
                        </div>
                        <div class="pro-form-group mb-0">
                            <label class="pro-form-label">Reason / Notes</label>
                            <textarea id="cable_return_reason" class="pro-form-control" rows="3" placeholder="e.g. Returned during account closure, Cable damaged, Still pending..."></textarea>
                        </div>
                    </div>
                    <div class="pro-modal-footer">
                        <button type="button" class="btn btn-pro-secondary" data-bs-dismiss="modal"><i class="fas fa-times mr-1"></i> Cancel</button>
                        <button type="button" class="btn btn-pro-info" onclick="saveCableReturn()"><i class="fas fa-check mr-1"></i> Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="onuReturnModal" tabindex="-1" aria-labelledby="onuReturnModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content pro-modal">
                <div class="pro-modal-header pro-modal-header-warning">
                    <div class="pro-modal-icon"><i class="fas fa-server"></i></div>
                    <div>
                        <h5 class="pro-modal-title">Manage ONU Return</h5>
                        <p class="pro-modal-sub">Update ONU equipment return for this client.</p>
                    </div>
                    <button type="button" class="pro-modal-close" data-bs-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>
                <form id="onu_return_form">
                    <div class="pro-modal-body">
                        <input type="hidden" id="onu_client_id">
                        <div class="pro-form-group">
                            <label class="pro-form-label">Client Name</label>
                            <input type="text" id="onu_client_name" class="pro-form-control" readonly>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="pro-form-group">
                                    <label class="pro-form-label">ONU Returned</label>
                                    <select id="onu_returned" class="pro-form-control">
                                        <option value="1">Yes — Returned</option>
                                        <option value="0">No — Not Returned</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="pro-form-group">
                                    <label class="pro-form-label">Return Date</label>
                                    <input type="date" id="onu_returned_at" class="pro-form-control">
                                </div>
                            </div>
                        </div>
                        <div class="pro-form-group mb-0">
                            <label class="pro-form-label">Reason / Notes</label>
                            <textarea id="onu_return_reason" class="pro-form-control" rows="3" placeholder="e.g. Returned during account closure, ONU damaged, Still pending..."></textarea>
                        </div>
                    </div>
                    <div class="pro-modal-footer">
                        <button type="button" class="btn btn-pro-secondary" data-bs-dismiss="modal"><i class="fas fa-times mr-1"></i> Cancel</button>
                        <button type="button" class="btn btn-pro-warning" onclick="saveOnuReturn()"><i class="fas fa-check mr-1"></i> Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @include('clients.partials.closed_styles')

@endsection

@section('scripts')
    @include('clients.partials.copy_script')
    @include('clients.partials.closed_scripts')
    @include('clients.partials.wallet_scripts')
    <script>
        // After settling a deposit / refunding an advance, just refresh the table.
        window.walletOnChange = function () {
            if (typeof window.closedTable !== 'undefined' && window.closedTable) { window.closedTable.ajax.reload(null, false); } else { window.location.reload(); }
        };
    </script>
@endsection
