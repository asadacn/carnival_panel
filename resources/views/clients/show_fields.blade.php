{{-- Client profile body: money at a glance + one tabbed card for everything about the client.
     Billing / Payments / Activity are re-rendered by GET clients/{id}/billing after an action (see clients/profile/scripts). --}}
@include('clients.partials.wallet_scripts')

<div id="cpSummary">
    @include('clients.profile.summary')
</div>

@php
    $openCount = $billing['open_count'];
    $tabs = [
        ['billing',  'fa-file-invoice-dollar', 'Billing',  $openCount ?: $billing['bills']->count(), $openCount ? 'is-alert' : '', 'cpBadgeBills'],
        ['payments', 'fa-receipt',             'Payments', $billing['payments_total_count'], '', 'cpBadgePayments'],
        ['wallet',   'fa-piggy-bank',          'Advance & Deposit', null, '', null],
        ['activity', 'fa-stream',              'Activity', null, '', null],
        ['details',  'fa-id-card',             'Details',  null, '', null],
        ['comments', 'fa-comments',            'Notes',    $client->comments_count ?? 0, '', null],
        ['sms-logs', 'fa-sms',                 'SMS',      $client->sms_logs_count ?? 0, '', 'clientSmsBadgeCount'],
    ];
@endphp

<div class="cp-card">
    <div class="cp-tabs-wrap">
        <ul class="nav cp-tabs" id="clientTabs" role="tablist">
            @foreach($tabs as [$id, $icon, $label, $count, $badgeClass, $badgeId])
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="{{ $id }}-tab" data-bs-toggle="tab" data-bs-target="#{{ $id }}"
                            type="button" role="tab" aria-controls="{{ $id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                        <i class="fas {{ $icon }}"></i><span>{{ $label }}</span>
                        @if($count !== null)
                            <span class="cp-badge {{ $badgeClass }}" @if($badgeId) id="{{ $badgeId }}" @endif>{{ $count }}</span>
                        @endif
                    </button>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="tab-content" id="clientTabsContent">
        <div class="tab-pane fade show active" id="billing" role="tabpanel" aria-labelledby="billing-tab">
            <div class="cp-pane" id="cpBillsPane">
                @include('clients.profile.bills')
            </div>
        </div>

        <div class="tab-pane fade" id="payments" role="tabpanel" aria-labelledby="payments-tab">
            <div class="cp-pane" id="cpPaymentsPane">
                @include('clients.profile.payments')
            </div>
        </div>

        <div class="tab-pane fade" id="wallet" role="tabpanel" aria-labelledby="wallet-tab">
            <div class="cp-pane pb-0">
                @include('clients.partials.wallet_cards')
            </div>
            @include('clients.partials.wallet_tab')
        </div>

        <div class="tab-pane fade" id="activity" role="tabpanel" aria-labelledby="activity-tab">
            <div class="cp-pane" id="cpActivityPane">
                @include('clients.profile.activity')
            </div>
        </div>

        <div class="tab-pane fade" id="details" role="tabpanel" aria-labelledby="details-tab">
            <div class="cp-pane">
                @include('clients.profile.details')
            </div>
        </div>

                <div class="tab-pane fade" id="comments" role="tabpanel">
                    <div class="p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="section-title-modern mb-0">
                                <i class="fas fa-comments me-2"></i>Client Notes & Comments
                            </h6>
                            <button type="button" class="btn btn-sm btn-cta-primary" onclick="openCommentModal({{ $client->id }}, '{{ addslashes($client->name) }}')">
                                <i class="fas fa-plus me-1"></i> Add Note
                            </button>
                        </div>

                        <div class="comment-feed-inline" id="commentFeedInline">
                            <div class="comment-loading-inline">
                                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                                Loading comments…
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="sms-logs" role="tabpanel">
                    <div class="p-4">
                        <!-- Top Header & Actions -->
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                            <div>
                                <h6 class="section-title-modern mb-1">
                                    <i class="fas fa-sms me-2"></i>SMS History & Delivery Reports
                                </h6>
                                <p class="text-muted small mb-0">Audit trail of all direct and bulk SMS messages sent to this client.</p>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="refreshClientSmsBtn" onclick="reloadClientSmsLogs()">
                                    <i class="fas fa-sync-alt me-1"></i> Refresh
                                </button>
                                <button type="button" class="btn btn-sm btn-cta-primary" onclick="setSmsId({{ $client->id }})" data-bs-toggle="modal" data-bs-target="#smsModal">
                                    <i class="fas fa-paper-plane me-1"></i> Send SMS
                                </button>
                            </div>
                        </div>

                        <!-- Client SMS Metric Mini-Cards -->
                        <div class="row g-3 mb-4">
                            <div class="col-sm-4">
                                <div class="p-3 bg-light rounded-3 border d-flex justify-content-between align-items-center shadow-xs">
                                    <div>
                                        <div class="text-muted small fw-semibold">Total SMS Sent</div>
                                        <h4 class="mb-0 fw-bold text-dark mt-1" id="statClientSmsTotal">{{ $clientSmsStats['total'] ?? ($client->sms_logs_count ?? 0) }}</h4>
                                    </div>
                                    <div class="bg-primary-subtle text-primary p-2 rounded-circle">
                                        <i class="fas fa-paper-plane fa-lg"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="p-3 bg-light rounded-3 border d-flex justify-content-between align-items-center shadow-xs">
                                    <div>
                                        <div class="text-muted small fw-semibold">Delivered / Sent</div>
                                        <h4 class="mb-0 fw-bold text-success mt-1" id="statClientSmsDelivered">{{ $clientSmsStats['delivered'] ?? 0 }}</h4>
                                    </div>
                                    <div class="bg-success-subtle text-success p-2 rounded-circle">
                                        <i class="fas fa-check-circle fa-lg"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="p-3 bg-light rounded-3 border d-flex justify-content-between align-items-center shadow-xs">
                                    <div>
                                        <div class="text-muted small fw-semibold">Failed</div>
                                        <h4 class="mb-0 fw-bold text-danger mt-1" id="statClientSmsFailed">{{ $clientSmsStats['failed'] ?? 0 }}</h4>
                                    </div>
                                    <div class="bg-danger-subtle text-danger p-2 rounded-circle">
                                        <i class="fas fa-times-circle fa-lg"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Filter Bar -->
                        <div class="row g-2 mb-3 align-items-center">
                            <div class="col-md-5 col-sm-6">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                    <input type="text" class="form-control border-start-0" id="smsSearchInput" placeholder="Search message text or phone..." onkeyup="debounceSmsSearch()">
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <select class="form-select form-select-sm" id="smsStatusFilter" onchange="reloadClientSmsLogs()">
                                    <option value="all">All Statuses</option>
                                    <option value="1">Delivered / Sent</option>
                                    <option value="0">Failed</option>
                                </select>
                            </div>
                        </div>

                        <!-- SMS Logs Feed Container -->
                        <div id="clientSmsLogsContainer">
                            @if(isset($clientSmsLogs))
                                @include('clients.tabs.sms_logs_table', ['smsLogs' => $clientSmsLogs, 'client' => $client])
                            @else
                                <div class="text-center py-4">
                                    <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                                    Loading SMS records...
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
    </div>
</div>

@push('scripts')
<script>
    // The Notes tab loads its comments when it is shown (clients/profile/scripts: shown.bs.tab).

    function loadInlineComments() {
        const feed = $('#commentFeedInline');
        feed.html('<div class="comment-loading-inline"><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>Loading comments…</div>');
        $.ajax({
            url: `/clients/${_commentClientId}/comments`,
            type: 'GET',
            success: function(res) {
                renderInlineComments(res.comments);
            },
            error: function() {
                feed.html('<div class="comment-loading-inline text-danger"><i class="fas fa-exclamation-circle me-2"></i>Failed to load comments</div>');
            }
        });
    }

    function renderInlineComments(comments) {
        const feed = $('#commentFeedInline');
        const typeMeta = {
            note:    { label: 'Note',  cls: 'badge-note',    icon: 'fa-sticky-note', gradient: 'linear-gradient(135deg,#E5267B,#C21766)' },
            info:    { label: 'Info',  cls: 'badge-info',    icon: 'fa-info-circle', gradient: 'linear-gradient(135deg,#0ea5e9,#0369a1)' },
            success: { label: 'Done',  cls: 'badge-success', icon: 'fa-check-circle', gradient: 'linear-gradient(135deg,#10b981,#047857)' },
            alert:   { label: 'Alert', cls: 'badge-alert',   icon: 'fa-exclamation-triangle', gradient: 'linear-gradient(135deg,#ef4444,#b91c1c)' },
        };

        if (!comments || comments.length === 0) {
            feed.html('<div class="comment-loading-inline"><i class="fas fa-comments me-2"></i>No notes yet. Click "Add Note" to get started.</div>');
            return;
        }

        let html = '<div class="comment-feed-list">';
        comments.forEach(function(c) {
            const meta = typeMeta[c.type] || typeMeta.note;
            const grad = _avatarGrad(c.author_name || '');
            const time = c.time_ago || '';
            const canDelete = c.is_mine ? `<button class="comment-delete-btn-inline" onclick="deleteComment(${c.id})"><i class="fas fa-trash-alt"></i></button>` : '';
            html += `<div class="comment-card-inline">
                <div class="comment-avatar-inline" style="background:${grad}">${c.author_initials || '?'}</div>
                <div class="comment-bubble-inline">
                    <div class="comment-bubble-top-inline">
                        <span class="comment-author-inline">${_esc(c.author_name || 'System')}</span>
                        <span class="comment-type-badge ${meta.cls}" style="background:${meta.gradient};color:#fff;"><i class="fas ${meta.icon}"></i> ${meta.label}</span>
                        <span class="comment-time-inline" title="${c.created_at || ''}">${_esc(time)}</span>
                    </div>
                    <p class="comment-body-text-inline">${_esc(c.body || '')}</p>
                    ${canDelete}
                </div>
            </div>`;
        });
        html += '</div>';
        feed.html(html);
    }

    // ===== SMS LOGS MANAGEMENT =====
    let smsSearchTimeout = null;

    function debounceSmsSearch() {
        clearTimeout(smsSearchTimeout);
        smsSearchTimeout = setTimeout(function() {
            reloadClientSmsLogs(1);
        }, 350);
    }

    function reloadClientSmsLogs(page = 1) {
        const container = $('#clientSmsLogsContainer');
        const refreshBtn = $('#refreshClientSmsBtn');
        const status = $('#smsStatusFilter').val() || 'all';
        const search = $('#smsSearchInput').val() || '';

        refreshBtn.find('i').addClass('fa-spin');
        container.css('opacity', '0.6');

        $.ajax({
            url: `{{ url('clients/' . $client->id . '/sms-logs') }}`,
            type: 'GET',
            data: {
                sms_page: page,
                status: status,
                search: search
            },
            success: function(res) {
                refreshBtn.find('i').removeClass('fa-spin');
                container.css('opacity', '1');

                if (res && res.html !== undefined) {
                    container.html(res.html);
                    if (res.stats) {
                        $('#statClientSmsTotal').text(res.stats.total || 0);
                        $('#statClientSmsDelivered').text(res.stats.delivered || 0);
                        $('#statClientSmsFailed').text(res.stats.failed || 0);
                        $('#clientSmsBadgeCount').text(res.stats.total || 0);
                    }
                }
            },
            error: function() {
                refreshBtn.find('i').removeClass('fa-spin');
                container.css('opacity', '1');
                container.html('<div class="alert alert-danger my-3"><i class="fas fa-exclamation-triangle me-2"></i>Failed to load SMS logs. Please try again.</div>');
            }
        });
    }

    // Intercept pagination clicks inside SMS log table
    $(document).on('click', '#clientSmsLogsContainer .sms-pagination-links a', function(e) {
        e.preventDefault();
        const href = $(this).attr('href');
        if (!href) return;
        const urlParams = new URLSearchParams(href.split('?')[1]);
        const page = urlParams.get('sms_page') || 1;
        reloadClientSmsLogs(page);
    });
</script>

@endpush

<style>
    .comment-feed-list { display: flex; flex-direction: column; gap: 14px; }
    .comment-card-inline {
        display: flex;
        gap: 10px;
        animation: commentSlideIn 0.3s ease;
    }
    @keyframes commentSlideIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:translateY(0); } }
    .comment-avatar-inline {
        width: 32px; height: 32px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 0.68rem;
        color: #fff;
        flex-shrink: 0;
        text-transform: uppercase;
        box-shadow: 0 2px 6px rgba(0,0,0,0.15);
    }
    .comment-bubble-inline {
        flex: 1;
        background: #fff;
        border-radius: 12px;
        padding: 12px 14px;
        box-shadow: 0 1px 4px rgba(0,0,0,0.05);
        border: 1px solid #e2e8f0;
        position: relative;
    }
    .comment-bubble-top-inline {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 6px;
    }
    .comment-author-inline { font-weight:700; font-size:0.8rem; color:#13224F; }
    .comment-type-badge { font-size:0.62rem; font-weight:700; padding:2px 8px; border-radius:20px; text-transform:uppercase; letter-spacing:0.3px; color:#fff; }
    .comment-time-inline { font-size:0.68rem; color:#94a3b8; margin-left:auto; }
    .comment-body-text-inline { font-size:0.85rem; color:#334155; line-height:1.5; white-space:pre-wrap; word-break:break-word; margin:0; }
    .comment-delete-btn-inline {
        position: absolute;
        top: 8px;
        right: 8px;
        background: none;
        border: none;
        color: #ef4444;
        font-size: 0.7rem;
        cursor: pointer;
        padding: 2px 6px;
        border-radius: 4px;
        opacity: 0.5;
        transition: all 0.2s;
    }
    .comment-delete-btn-inline:hover { opacity: 1; background: #fee2e2; }
</style>
