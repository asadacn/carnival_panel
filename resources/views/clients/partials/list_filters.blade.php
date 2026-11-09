{{-- Search + sort + filter chips for the Clients list. State and behaviour: clients/partials/list_scripts.blade.php.
     Chips are grouped by what they filter: one chip per group can be on, groups combine
     (Active + Has due + Bijoy = active Bijoy clients who owe money). --}}
<div class="card cl-hub shadow-sm mb-3" id="cl-hub">
    <div class="card-body p-3">
        <div class="cl-toolbar">
            <div class="cl-search">
                <i class="fas fa-search cl-search-icon"></i>
                <input type="search" id="custom-client-search" class="form-control"
                       placeholder="Search name, customer ID, phone, address, package…"
                       autocomplete="off" spellcheck="false" inputmode="search" aria-label="Search clients">
                <button type="button" class="cl-search-clear d-none" id="clear-search-btn" title="Clear search (Esc)" aria-label="Clear search">
                    <i class="fas fa-times-circle"></i>
                </button>
                <kbd class="cl-kbd d-none d-md-inline" title="Press / to search">/</kbd>
            </div>

            <div class="cl-sort">
                <label for="cl-sort-select" class="visually-hidden">Sort clients by</label>
                <i class="fas fa-sort-amount-down"></i>
                <select id="cl-sort-select" class="form-select">
                    <option value="newest">Newest first</option>
                    <option value="oldest">Oldest first</option>
                    <option value="name">Name A → Z</option>
                    <option value="expiry">Expiry date: earliest first</option>
                    <option value="expiry_desc">Expiry date: latest first</option>
                    <option value="due">Highest due first</option>
                    <option value="custom" hidden>Sorted by column</option>
                </select>
            </div>
        </div>

        <div class="cl-chips" id="quick-filter-chips">
            <div class="cl-chip-group">
                <button type="button" class="chip-btn chip-btn-all active" data-filter-type="all">All clients</button>
            </div>

            <div class="cl-chip-group">
                <span class="cl-chip-label">Status</span>
                <button type="button" class="chip-btn" data-filter-type="status" data-filter-value="Active">
                    <i class="fas fa-check-circle text-success"></i> Active
                </button>
                <button type="button" class="chip-btn" data-filter-type="status" data-filter-value="Expired">
                    <i class="fas fa-clock text-danger"></i> Expired
                </button>
                <button type="button" class="chip-btn" data-filter-type="status" data-filter-value="Registered">
                    <i class="fas fa-user-plus text-primary"></i> Registered
                </button>
                <button type="button" class="chip-btn" data-filter-type="status" data-filter-value="Closed">
                    <i class="fas fa-user-slash text-secondary"></i> Closed
                </button>
            </div>

            <div class="cl-chip-group">
                <span class="cl-chip-label">Billing</span>
                <button type="button" class="chip-btn" data-filter-type="due" data-filter-value="has_due">
                    <i class="fas fa-exclamation-triangle text-warning"></i> Has unpaid due
                </button>
                <button type="button" class="chip-btn" data-filter-type="due" data-filter-value="no_due">
                    <i class="fas fa-check text-success"></i> Fully paid
                </button>
                <button type="button" class="chip-btn" data-filter-type="due" data-filter-value="has_advance">
                    <i class="fas fa-piggy-bank text-info"></i> Has advance
                </button>
            </div>

            @if($ispOptions->count() > 0)
                <div class="cl-chip-group">
                    <span class="cl-chip-label">ISP</span>
                    @foreach($ispOptions as $ispCode)
                        <button type="button" class="chip-btn" data-filter-type="isp" data-filter-value="{{ strtolower($ispCode) }}">
                            <i class="fas {{ strtolower($ispCode) === 'bijoy' ? 'fa-broadcast-tower text-info' : 'fa-wifi text-primary' }}"></i> {{ ucfirst($ispCode) }}
                        </button>
                    @endforeach
                </div>
            @endif

            <div class="cl-chip-group">
                <span class="cl-chip-label">Equipment</span>
                <button type="button" class="chip-btn" data-filter-type="onu" data-filter-value="free">
                    <i class="fas fa-gift text-info"></i> Free ONU
                </button>
                <button type="button" class="chip-btn" data-filter-type="cable" data-filter-value="returned">
                    <i class="fas fa-plug text-success"></i> Cable returned
                </button>
            </div>
        </div>

        <div class="cl-summary" id="cl-summary" aria-live="polite">
            <span class="cl-summary-count" id="cl-summary-count">Loading clients…</span>
            <span id="cl-summary-tokens" class="d-contents"></span>
            <button type="button" class="cl-clear-all js-clear-all d-none" id="reset-filters-btn">
                <i class="fas fa-undo me-1"></i> Clear search &amp; filters
            </button>
        </div>
    </div>
</div>
