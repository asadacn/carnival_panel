@extends('layouts.app')
@section('title')
    Bulk Communications
@endsection

@section('css')
<style>
    /* Modern UI Custom Design Tokens */
    .card-custom {
        border-radius: 12px;
        border: none;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        background: #ffffff;
    }

    .nav-tabs-custom {
        border-bottom: none;
        background: #f4f6f9;
        padding: 6px;
        border-radius: 10px;
        gap: 6px;
    }

    .nav-tabs-custom .nav-link {
        border: none !important;
        border-radius: 8px !important;
        color: #6c757d;
        font-weight: 600;
        padding: 12px 24px;
        transition: all 0.25s ease;
    }

    .nav-tabs-custom .nav-link:hover {
        color: #34395e;
        background: rgba(255, 255, 255, 0.6);
    }

    .nav-tabs-custom .nav-link.active#sms-tab {
        background: linear-gradient(135deg, #6777ef 0%, #3549e6 100%) !important;
        color: #ffffff !important;
        box-shadow: 0 4px 14px rgba(103, 119, 239, 0.35);
    }

    .nav-tabs-custom .nav-link.active#voice-tab {
        background: linear-gradient(135deg, #11cdef 0%, #11988d 100%) !important;
        color: #ffffff !important;
        box-shadow: 0 4px 14px rgba(17, 205, 239, 0.35);
    }

    .form-group label {
        font-weight: 600;
        color: #34395e;
        margin-bottom: 6px;
        font-size: 0.9rem;
    }

    .form-control-custom {
        border-radius: 8px;
        border: 1.5px solid #e4e6fc;
        padding: 10px 14px;
        font-size: 0.95rem;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-control-custom:focus {
        border-color: #6777ef;
        box-shadow: 0 0 0 3px rgba(103, 119, 239, 0.15);
    }

    .input-icon-group {
        position: relative;
    }

    .input-icon-group i {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #a5a8ad;
        z-index: 10;
    }

    .input-icon-group select, .input-icon-group input {
        padding-left: 40px !important;
    }

    .badge-preview {
        padding: 8px 14px;
        font-size: 0.88rem;
        border-radius: 20px;
        font-weight: 600;
    }

    .tracker-card {
        border-radius: 12px;
        border-top: 4px solid #11cdef;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
    }

    .stat-box {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 12px;
        text-align: center;
        transition: all 0.2s;
    }

    .stat-box:hover {
        background: #f1f3f5;
    }

    .stat-number {
        font-size: 1.4rem;
        font-weight: 700;
    }

    .pulse-indicator {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 6px;
    }

    .pulse-processing {
        background-color: #11cdef;
        box-shadow: 0 0 0 0 rgba(17, 205, 239, 0.7);
        animation: pulse 1.6s infinite;
    }

    .pulse-complete {
        background-color: #2dce89;
    }

    .pulse-failed {
        background-color: #f5365c;
    }

    .bulk-preview-modal {
        border-radius: 16px !important;
        box-shadow: 0 14px 40px rgba(0, 0, 0, 0.22) !important;
    }

    .bulk-preview-modal .swal2-title {
        font-size: 1.35rem;
        color: #34395e;
        font-weight: 800;
    }

    .bulk-preview-modal .swal2-content {
        color: #34395e;
    }

    .bulk-preview-modal .preview-detail-list {
        background: #f8f9fa;
        border-radius: 12px;
        border: 1px solid #e8eef4;
        padding: 14px;
    }

    .bulk-preview-modal .preview-detail-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 9px 0;
        border-bottom: 1px solid rgba(52, 57, 94, 0.08);
    }

    .bulk-preview-modal .preview-detail-row:last-child {
        border-bottom: 0;
    }

    .bulk-preview-modal .preview-detail-label {
        color: #516073;
        font-weight: 700;
        font-size: 0.84rem;
        letter-spacing: 0.02em;
    }

    .bulk-preview-modal .preview-detail-value {
        color: #17293b;
        font-weight: 600;
        font-size: 0.88rem;
        text-align: right;
    }

    .month-chip {
        border: 1.5px solid #e4e6fc;
        border-radius: 8px;
        padding: 8px 10px;
        background: #ffffff;
        cursor: pointer;
        transition: all 0.2s ease;
        font-size: 0.88rem;
        font-weight: 600;
        color: #516073;
    }

    .month-chip:hover {
        border-color: #6777ef;
    }

    .month-chip-month-active {
        border-color: #6777ef;
        background: rgba(103, 119, 239, 0.1);
        color: #3549e6;
    }

    .month-chip-year-active {
        border-color: #11cdef;
        background: rgba(17, 205, 239, 0.12);
        color: #11988d;
    }

    .month-chip-count {
        font-size: 0.72rem;
        font-weight: 700;
    }

    @keyframes pulse {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(17, 205, 239, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 8px rgba(17, 205, 239, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(17, 205, 239, 0); }
    }
</style>
@endsection

@section('content')
    <section class="section">
        <div class="section-header d-flex justify-content-between align-items-center mb-4 cv-band">
            <div>
                <h3 class="page__heading m-0 text-dark fw-bold">Bulk Communications</h3>
                <small class="text-muted">Broadcast SMS and Voice Campaign Portal</small>
            </div>
            <div class="filter-container d-flex align-items-center flex-wrap" style="gap:10px;">
                <span class="bc-balance is-unknown" id="sms-balance-chip" title="SMS balance at the gateway (BDT)">
                    <i class="fas fa-wallet"></i>
                    <span class="bc-balance-text">SMS balance: {{ is_numeric($smsBalance) ? '৳' . number_format((float) $smsBalance, 2) : 'unknown' }}</span>
                    <button type="button" title="Check again"><i class="fas fa-sync-alt"></i></button>
                </span>
                <a href="{{ route('sms_log') }}" class="btn btn-outline-secondary rounded-pill px-3">
                    <i class="fas fa-history mr-1"></i> SMS log
                </a>
                <a href="{{ route('sMSTEMPALTES.index') }}" class="btn btn-outline-primary rounded-pill px-4">
                    <i class="fas fa-arrow-left mr-1"></i> @lang('crud.back')
                </a>
            </div>
        </div>

        <div class="content">
            @include('stisla-templates::common.errors')

            <div id="unfinished-banner"></div>

            <div class="section-body">
                <div class="row">
                    <!-- Left Column: Bulk Forms -->
                    <div class="col-lg-8 mb-4">
                        <div class="card card-custom">
                            <div class="card-body p-4">

                                <!-- Custom Nav Tabs -->
                                <ul class="nav nav-pills nav-tabs-custom mb-4" id="bulkCommsTab" role="tablist">
                                    <li class="nav-item flex-fill text-center" role="presentation">
                                        <a class="nav-link active" id="sms-tab" data-toggle="tab" href="#bulkSms" role="tab" aria-controls="bulkSms" aria-selected="true">
                                            <i class="fas fa-comment-alt mr-2"></i> Bulk SMS
                                        </a>
                                    </li>
                                    <li class="nav-item flex-fill text-center" role="presentation">
                                        <a class="nav-link" id="voice-tab" data-toggle="tab" href="#bulkVoice" role="tab" aria-controls="bulkVoice" aria-selected="false">
                                            <i class="fas fa-phone-alt mr-2"></i> Bulk Voice Broadcast 🗣️
                                        </a>
                                    </li>
                                </ul>

                                <div class="tab-content" id="bulkCommsTabContent">

                                    <!-- TAB 1: BULK SMS -->
                                    <div class="tab-pane fade show active" id="bulkSms" role="tabpanel" aria-labelledby="sms-tab">
                                        <div class="d-flex align-items-center justify-content-between mb-3">
                                            <h5 class="m-0 text-primary font-weight-bold">
                                                <i class="fas fa-paper-plane mr-2"></i> Send Bulk Text SMS
                                            </h5>
                                            <span class="badge badge-light border text-muted">Direct SMS</span>
                                        </div>
                                        <hr class="mt-2 mb-4">

                                        <form id="sms_form" action="{{ route('bulk_sms') }}" method="POST">
                                            @csrf

                                            <div class="form-group mb-3">
                                                <label for="sms_client_status">Select Clients Group:</label>
                                                <div class="input-icon-group">
                                                    <i class="fas fa-users"></i>
                                                    <select name="client_status" id="sms_client_status" class="form-control form-control-custom" required>
                                                        <option value="">Choose target client group...</option>
                                                        <option value="custom">Custom Numbers List</option>
                                                        <option value="expired">Expired Clients</option>
                                                        <option value="active">Active Clients</option>
                                                        <option value="registered">Registered Clients</option>
                                                        <option value="expired_this_month">Expired This Month ({{ $expired_this_month }} Clients)</option>
                                                        <option value="expired_selected_months">Expired Selected Months</option>
                                                        <option value="expired_today">Expired Today ({{ $expired_today }} Clients)</option>
                                                        <option value="expiring">Expiring Tomorrow ({{ $expiring_soon }} Clients)</option>
                                                        <option value="area_wise">Area Wise Clients</option>
                                                    </select>
                                                </div>
                                            </div>

                                            @include('bulksms.partials.month_filter', ['prefix' => 'sms', 'monthCounts' => $expiredMonthCounts, 'years' => $expiredYears])

                                            <div class="form-group mb-3">
                                                <label for="sms_isp_code">Filter by ISP Provider:</label>
                                                <div class="border rounded p-3 bg-light" id="sms_isp_code">
                                                    <div class="row">
                                                        <div class="col-md-4 col-sm-6 col-12 mb-2">
                                                            <label class="d-flex align-items-center gap-2 mb-0">
                                                                <input type="checkbox" name="isp_code[]" value="carnival" class="form-check-input">
                                                                <span>🎪 Carnival</span>
                                                            </label>
                                                        </div>
                                                        <div class="col-md-4 col-sm-6 col-12 mb-2">
                                                            <label class="d-flex align-items-center gap-2 mb-0">
                                                                <input type="checkbox" name="isp_code[]" value="bijoy" class="form-check-input">
                                                                <span>⚡ Bijoy</span>
                                                            </label>
                                                        </div>
                                                        <div class="col-md-4 col-sm-6 col-12 mb-2">
                                                            <label class="d-flex align-items-center gap-2 mb-0">
                                                                <input type="checkbox" name="isp_code[]" value="icc" class="form-check-input">
                                                                <span>📡 ICC</span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                                <small class="form-text text-muted">Choose one or more ISP codes for the target group.</small>
                                            </div>

                                            <div class="form-group mb-3">
                                                <label for="sms_area_code">Filter by Client Address:</label>
                                                <div class="border rounded p-3 bg-light">
                                                    <select name="area[]" id="sms_area_code" class="form-control form-control-custom select2" multiple="multiple" data-placeholder="Search and choose client address...">
                                                        @foreach ($clientAddresses as $address)
                                                            <option value="{{ $address }}">{{ $address }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <small class="form-text text-muted">Search and choose one or more client address strings for the target group.</small>
                                            </div>

                                            <div class="form-group mb-3" id="sms_custom_numbers_div" style="display:none;">
                                                <label for="sms_custom_numbers">Custom Mobile Numbers (One per line):</label>
                                                <textarea name="custom_contacts" id="sms_custom_numbers" class="form-control form-control-custom" rows="4"
                                                    placeholder="e.g.&#10;01712345678&#10;01812345678"></textarea>
                                                <small class="form-text text-muted">Enter numbers without '88' prefix. One contact per line.</small>
                                            </div>

                                            <div class="form-group mb-3">
                                                <label for="temp">Load Predefined Template:</label>
                                                <div class="input-icon-group">
                                                    <i class="fas fa-file-alt"></i>
                                                    <select id="temp" class="form-control form-control-custom">
                                                        <option value="">Select a message template...</option>
                                                        @foreach ($templates as $template)
                                                            <option value="{{ $template->sms_template }}">{{ $template->title }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="form-group mb-4">
                                                <div class="d-flex justify-content-between align-items-center flex-wrap mb-1" style="gap:6px;">
                                                    <label for="sms-body" class="m-0">SMS Body Content:</label>
                                                    <span id="sms-counter" class="badge badge-light border px-2 py-1" style="white-space:normal;text-align:left;">
                                                        Characters: <span class="length text-dark fw-bold">0</span> |
                                                        SMS: <span class="messages text-primary fw-bold">0</span> |
                                                        Left in this SMS: <span class="remaining text-success fw-bold">70</span>
                                                    </span>
                                                </div>
                                                <textarea name="sms_body" id="sms-body" style="min-height: 120px;" class="form-control form-control-custom"
                                                    placeholder="Type your SMS message content here..." required></textarea>
                                                <div class="bc-unit-note">Sent as Unicode so Bangla works: 70 characters per SMS, 67 per part when it is longer (English text too).</div>
                                            </div>

                                            <div class="bc-test">
                                                <label for="test_number"><i class="fas fa-vial"></i> Send a test to my phone first:</label>
                                                <input type="tel" id="test_number" class="form-control form-control-sm form-control-custom" placeholder="01XXXXXXXXX" inputmode="tel" autocomplete="off">
                                                <button type="button" id="btn_send_test" class="btn btn-outline-info btn-sm rounded-pill px-3"><i class="fas fa-vial"></i> Send test</button>
                                            </div>

                                            <div class="d-flex justify-content-between align-items-center pt-2 border-top flex-wrap gap-2">
                                                <div>
                                                    <button type="button" onclick="previewContacts('sms', false, 'info')" class="btn btn-outline-info rounded-pill px-3 mr-2">
                                                        <i class="fas fa-eye mr-1"></i> Preview Contacts
                                                    </button>
                                                    <button type="button" onclick="resetText()" class="btn btn-outline-secondary rounded-pill px-3">
                                                        <i class="fas fa-redo mr-1"></i> Reset
                                                    </button>
                                                </div>
                                                <button type="button" id="btn_send_sms" onclick="confirmAndSend('sms')" class="btn btn-success rounded-pill px-4 shadow-sm" disabled title="Choose who gets it and write the message first">
                                                    <i class="fas fa-paper-plane mr-1"></i> Send Bulk SMS
                                                </button>
                                            </div>
                                            <div id="sms_preview_result" class="bc-audience" aria-live="polite"></div>
                                        </form>
                                    </div>

                                    <!-- TAB 2: BULK VOICE MESSAGE -->
                                    <div class="tab-pane fade" id="bulkVoice" role="tabpanel" aria-labelledby="voice-tab">
                                        <div class="d-flex align-items-center justify-content-between mb-3">
                                            <h5 class="m-0 text-info font-weight-bold">
                                                <i class="fas fa-broadcast-tower mr-2"></i> Elit Call Voice Broadcast
                                            </h5>
                                            <span class="badge badge-info px-3 py-1 rounded-pill">Elit Call API Integration</span>
                                        </div>
                                        <hr class="mt-2 mb-4">

                                        <form action="{{ route('bulk_voice_campaign') }}" method="POST" id="voice_campaign_form">
                                            @csrf

                                            <div class="form-group mb-3">
                                                <label for="voice_client_status">Select Target Audience Group:</label>
                                                <div class="input-icon-group">
                                                    <i class="fas fa-users"></i>
                                                    <select name="client_status" id="voice_client_status" class="form-control form-control-custom" required>
                                                        <option value="">Choose target client group...</option>
                                                        <option value="custom">Custom Numbers List</option>
                                                        <option value="expired">Expired Clients</option>
                                                        <option value="registered">Registered Clients</option>
                                                        <option value="active">Active Clients</option>
                                                        <option value="expired_this_month">Expired This Month ({{ $expired_this_month }} Clients)</option>
                                                        <option value="expired_selected_months">Expired Selected Months</option>
                                                        <option value="expired_today">Expired Today ({{ $expired_today }} Clients)</option>
                                                        <option value="expiring">Expiring Tomorrow ({{ $expiring_soon }} Clients)</option>
                                                        <option value="area_wise">Area Wise Clients</option>
                                                    </select>
                                                </div>
                                            </div>

                                            @include('bulksms.partials.month_filter', ['prefix' => 'voice', 'monthCounts' => $expiredMonthCounts, 'years' => $expiredYears])

                                            <div class="form-group mb-3">
                                                <label for="voice_isp_code">Filter by ISP Provider:</label>
                                                <div class="border rounded p-3 bg-light" id="voice_isp_code">
                                                    <div class="row">
                                                        <div class="col-md-4 col-sm-6 col-12 mb-2">
                                                            <label class="d-flex align-items-center gap-2 mb-0">
                                                                <input type="checkbox" name="isp_code[]" value="carnival" class="form-check-input">
                                                                <span>🎪 Carnival</span>
                                                            </label>
                                                        </div>
                                                        <div class="col-md-4 col-sm-6 col-12 mb-2">
                                                            <label class="d-flex align-items-center gap-2 mb-0">
                                                                <input type="checkbox" name="isp_code[]" value="bijoy" class="form-check-input">
                                                                <span>⚡ Bijoy</span>
                                                            </label>
                                                        </div>
                                                        <div class="col-md-4 col-sm-6 col-12 mb-2">
                                                            <label class="d-flex align-items-center gap-2 mb-0">
                                                                <input type="checkbox" name="isp_code[]" value="icc" class="form-check-input">
                                                                <span>📡 ICC</span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                                <small class="form-text text-muted">Choose one or more ISP codes for the target group.</small>
                                            </div>

                                            <div class="form-group mb-3">
                                                <label for="voice_area_code">Filter by Client Address:</label>
                                                <div class="border rounded p-3 bg-light">
                                                    <select name="area[]" id="voice_area_code" class="form-control form-control-custom select2" multiple="multiple" data-placeholder="Search and choose client address...">
                                                        @foreach ($clientAddresses as $address)
                                                            <option value="{{ $address }}">{{ $address }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <small class="form-text text-muted">Search and choose one or more client address strings for the target group.</small>
                                            </div>

                                            <div class="form-group mb-3" id="voice_custom_numbers_div" style="display:none;">
                                                <label for="voice_custom_numbers">Custom Mobile Numbers (One per line):</label>
                                                <textarea name="custom_contacts" id="voice_custom_numbers" class="form-control form-control-custom" rows="4"
                                                    placeholder="e.g.&#10;01712345678&#10;01812345678"></textarea>
                                                <small class="form-text text-muted">Numbers will be auto-formatted to '8801XXXXXXXXX' for Elit Call API.</small>
                                            </div>

                                            <div class="form-group mb-3">
                                                <label for="broadcast_id">Voice message to play:</label>
                                                <div class="d-flex align-items-center" style="gap:8px;">
                                                    <div class="input-icon-group flex-grow-1">
                                                        <i class="fas fa-microphone-alt"></i>
                                                        <select name="broadcast_id" id="broadcast_id" class="form-control form-control-custom" required>
                                                            <option value="">Select a saved voice message…</option>
                                                            @foreach ($voiceBroadcasts as $voice)
                                                                <option value="{{ $voice['id'] }}" data-saved="1">#{{ $voice['id'] }} — {{ $voice['name'] }}</option>
                                                            @endforeach
                                                            <option value="custom_id">➕ Use another voice message ID…</option>
                                                        </select>
                                                    </div>
                                                    <button type="button" id="btn_drop_broadcast" class="btn btn-outline-danger btn-sm rounded-pill" style="display:none;" title="Remove it from this list"><i class="fas fa-trash-alt"></i></button>
                                                </div>
                                                <div id="custom_broadcast_div" class="mt-2 p-3 border rounded bg-light" style="display:none;">
                                                    <div class="row">
                                                        <div class="col-md-5 mb-2">
                                                            <input type="number" id="custom_broadcast_input" class="form-control form-control-custom border-warning" placeholder="Approved voice message ID (e.g. 12345)" min="1">
                                                        </div>
                                                        <div class="col-md-7 mb-2">
                                                            <input type="text" id="custom_broadcast_name" class="form-control form-control-custom" maxlength="80" placeholder="A name to recognise it (optional)">
                                                        </div>
                                                    </div>
                                                    <label class="d-flex align-items-center gap-2 mb-0 small">
                                                        <input type="checkbox" id="custom_broadcast_save" class="form-check-input" checked>
                                                        <span>Save it in the list for next time</span>
                                                    </label>
                                                </div>
                                                <small class="form-text text-muted">The approved voice message (audio) ID from your Elit Call dashboard. Saved ones appear in this list: no code change needed.</small>
                                            </div>

                                            <div class="form-group mb-3">
                                                <label for="campaign_title">Campaign Identifier Title:</label>
                                                <div class="input-icon-group">
                                                    <i class="fas fa-tag"></i>
                                                    <input type="text" name="campaign_title" id="campaign_title" class="form-control form-control-custom"
                                                        placeholder="E.g. Nov Campaign - Expiring Tomorrow"
                                                        value="Voice Campaign - {{ now()->format('M d, Y H:i:s') }}" required>
                                                </div>
                                                <small class="form-text text-muted">Supports Bengali and Alphanumeric text. Automatically appended with unique timestamp.</small>
                                            </div>

                                            <div class="form-group mb-4">
                                                <label for="sender">Caller ID (Sender):</label>
                                                <div class="input-icon-group">
                                                    <i class="fas fa-phone-square"></i>
                                                    <input type="text" name="sender" id="sender" class="form-control form-control-custom bg-light"
                                                        value="{{ $voiceCallerId }}" required readonly>
                                                </div>
                                                <small class="form-text text-muted">Your registered Elit Call virtual number.</small>
                                            </div>

                                            <div class="d-flex justify-content-between align-items-center pt-2 border-top flex-wrap gap-2">
                                                <div>
                                                    <button type="button" onclick="previewContacts('voice', false, 'info')" class="btn btn-outline-info rounded-pill px-3 mr-2">
                                                        <i class="fas fa-eye mr-1"></i> Preview Contacts
                                                    </button>
                                                    <button type="reset" class="btn btn-outline-secondary rounded-pill px-3">
                                                        <i class="fas fa-redo mr-1"></i> Reset
                                                    </button>
                                                </div>
                                                <button type="button" id="btn_send_voice" onclick="confirmAndSend('voice')" class="btn btn-info rounded-pill px-4 shadow-sm text-white">
                                                    <i class="fas fa-bullhorn mr-1"></i> Start Voice Campaign
                                                </button>
                                            </div>
                                            <div id="voice_preview_result" class="bc-audience" aria-live="polite"></div>
                                        </form>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Campaign Status Tracker Widget -->
                    <div class="col-lg-4">
                        <div class="card card-custom tracker-card sticky-top" style="top: 20px;">
                            <div class="card-header bg-transparent border-0 pb-0 pt-4">
                                <h5 class="card-title text-dark font-weight-bold m-0">
                                    <i class="fas fa-chart-pie text-info mr-2"></i> Voice Campaign Tracker
                                </h5>
                                <small class="text-muted">Live status query via Elit Call API</small>
                            </div>
                            <div class="card-body">
                                <div class="form-group mb-3">
                                    <label for="check_campaign_id">Enter Campaign ID:</label>
                                    <div class="input-group">
                                        <input type="number" id="check_campaign_id" class="form-control form-control-custom" placeholder="e.g., 67890">
                                        <div class="input-group-append">
                                            <button class="btn btn-info text-white rounded-right px-3" type="button" id="btn_check_status" onclick="checkCampaignStatus()">
                                                <i class="fas fa-search mr-1"></i> Query
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <small class="text-muted font-weight-bold d-block mb-2">Recent campaigns</small>
                                    <ul class="vh-list" id="voice_history"></ul>
                                </div>

                                <div id="campaign_status_result" class="mt-4" style="display:none;">
                                    <div class="p-3 bg-light rounded-lg border mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="text-muted small">Campaign Title</span>
                                            <span id="res_campaign_status" class="badge rounded-pill px-3 py-1"></span>
                                        </div>
                                        <h6 id="res_campaign_title" class="text-dark font-weight-bold mb-0 text-truncate"></h6>
                                    </div>

                                    <!-- Visual Progress Bar -->
                                    <div class="mb-3">
                                        <small class="text-muted font-weight-bold">Call Delivery Progress:</small>
                                        <div class="progress mt-1" style="height: 10px; border-radius: 6px;">
                                            <div id="prog_answered" class="progress-bar bg-success" role="progressbar" style="width: 0%"></div>
                                            <div id="prog_no_answer" class="progress-bar bg-warning" role="progressbar" style="width: 0%"></div>
                                            <div id="prog_failed" class="progress-bar bg-danger" role="progressbar" style="width: 0%"></div>
                                        </div>
                                    </div>

                                    <div class="row g-2 text-center">
                                        <div class="col-6 mb-2">
                                            <div class="stat-box">
                                                <small class="text-muted d-block">Total Scheduled</small>
                                                <span id="res_total_calls" class="stat-number text-primary">0</span>
                                            </div>
                                        </div>
                                        <div class="col-6 mb-2">
                                            <div class="stat-box">
                                                <small class="text-success d-block">Answered</small>
                                                <span id="res_answered_calls" class="stat-number text-success">0</span>
                                            </div>
                                        </div>
                                        <div class="col-6 mb-2">
                                            <div class="stat-box">
                                                <small class="text-warning d-block">No Answer</small>
                                                <span id="res_no_answer_calls" class="stat-number text-warning">0</span>
                                            </div>
                                        </div>
                                        <div class="col-6 mb-2">
                                            <div class="stat-box">
                                                <small class="text-danger d-block">Failed / Rejected</small>
                                                <span id="res_failed_calls" class="stat-number text-danger">0</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-check form-switch mt-3 d-flex align-items-center">
                                        <input class="form-check-input mr-2" type="checkbox" id="auto_refresh_toggle">
                                        <label class="form-check-label text-muted small" for="auto_refresh_toggle">
                                            Auto-refresh status every 10s
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
<script src="{{ asset('js/sms_counter.min.js') }}"></script>
<script>
    var autoRefreshTimer = null;

    $(document).ready(function() {
        $('#sms_area_code, #voice_area_code').select2({
            width: '100%',
            placeholder: 'Search and choose client address...',
            allowClear: true
        });

        // Initialize SMS Counter
        $('#sms-body').countSms('#sms-counter');

        // Dynamic Title Generator for Voice Campaign
        function updateVoiceTitle() {
            var status = $('#voice_client_status').val();
            var voiceId = $('#broadcast_id').val();
            if (!status || !voiceId) { return; }

            // "Expiring Tomorrow (8 Clients)" -> "Expiring Tomorrow": the count would be out of date by the time it is read
            var groupText = status === 'custom' ? 'Custom Numbers' : $.trim($('#voice_client_status option:selected').text()).replace(/\s*\(\d+\s*clients?\)$/i, '');
            var voiceText;

            if (voiceId === 'custom_id') {
                var typedId = $.trim($('#custom_broadcast_input').val());
                voiceText = $.trim($('#custom_broadcast_name').val()) || (typedId ? 'Voice #' + typedId : '');
            } else {
                voiceText = $.trim($('#broadcast_id option:selected').text()).replace(/^#\d+\s*[—-]\s*/, '');   // "#1679 — Name" -> "Name"
            }

            $('#campaign_title').val('Voice - ' + groupText + (voiceText ? ' - ' + voiceText : ''));
        }
        $('#voice_client_status, #broadcast_id').on('change', updateVoiceTitle);
        $('#custom_broadcast_input, #custom_broadcast_name').on('input', updateVoiceTitle);

        // Toggle Custom Numbers Input (SMS)
        $('#sms_client_status').on('change', function() {
            if ($(this).val() === 'custom') {
                $('#sms_custom_numbers_div').slideDown(200);
                $('#sms_custom_numbers').prop('required', true);
            } else {
                $('#sms_custom_numbers_div').slideUp(200);
                $('#sms_custom_numbers').prop('required', false).val('');
            }

            toggleMonthFilter('sms', $(this).val() === 'expired_selected_months');
        });

        // Toggle Custom Numbers Input (Voice)
        $('#voice_client_status').on('change', function() {
            if ($(this).val() === 'custom') {
                $('#voice_custom_numbers_div').slideDown(200);
                $('#voice_custom_numbers').prop('required', true);
            } else {
                $('#voice_custom_numbers_div').slideUp(200);
                $('#voice_custom_numbers').prop('required', false).val('');
            }

            toggleMonthFilter('voice', $(this).val() === 'expired_selected_months');
        });

        // Toggle Custom Broadcast ID Input
        $('#broadcast_id').on('change', function() {
            if ($(this).val() === 'custom_id') {
                $('#custom_broadcast_div').slideDown(200);
                $('#custom_broadcast_input').prop('required', true);
            } else {
                $('#custom_broadcast_div').slideUp(200);
                $('#custom_broadcast_input').prop('required', false).val('');
                $('#custom_broadcast_name').val('');
            }
        });

        // Form Submission custom broadcast ID handler
        $('#voice_campaign_form').on('submit', function(e) {
            if ($('#broadcast_id').val() === 'custom_id') {
                var customVal = $('#custom_broadcast_input').val();
                if (!customVal) {
                    e.preventDefault();
                    Swal.close();
                    Swal.fire('Input Required', 'Please enter a valid custom Broadcast ID.', 'warning');
                    return false;
                }
                $(this).append('<input type="hidden" name="broadcast_id" value="' + customVal + '">');
                $('#broadcast_id').prop('disabled', true);
            }
        });

        // Month filter chip interactions
        $(document).on('change', '.month-filter .month-input, .month-filter .year-input', function() {
            syncMonthFilterState($(this).data('filter'));
        });

        $(document).on('click', '.month-select-all', function(e) {
            e.preventDefault();
            var prefix = $(this).data('target');
            var inputs = getMonthFilterInputs(prefix);
            inputs.prop('checked', true);
            syncMonthFilterState(prefix);
        });

        $(document).on('click', '.month-clear', function(e) {
            e.preventDefault();
            var prefix = $(this).data('target');
            getMonthFilterInputs(prefix).prop('checked', false);
            syncMonthFilterState(prefix);
        });

        // Auto Refresh Toggle Listener
        $('#auto_refresh_toggle').on('change', function() {
            if (this.checked) {
                autoRefreshTimer = setInterval(function() {
                    checkCampaignStatus(true);
                }, 10000);
            } else {
                if (autoRefreshTimer) clearInterval(autoRefreshTimer);
            }
        });
    });

    // SMS Template Auto-Fill
    $('#temp').on('change', function() {
        if (this.value) {
            $('#sms-body').val(this.value);
            $('#sms-body').countSms('#sms-counter');
        }
    });

    function escapeHtml(value) {
        return String(value).replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function resetText() {
        $("#sms-body").val('').countSms('#sms-counter');
        $('#sms_client_status').val('').trigger('change');
        $('#temp').val('');
        $('#sms_preview_result').hide();
    }

    // Tab Navigation
    $('#bulkCommsTab a').on('click', function (e) {
        e.preventDefault();
        $(this).tab('show');
    });

    var MONTH_NAMES = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July',
        'August', 'September', 'October', 'November', 'December'];

    function getMonthFilterInputs(prefix) {
        return $('#' + prefix + '_months_div input[type="checkbox"]');
    }

    function toggleMonthFilter(prefix, show) {
        var $div = $('#' + prefix + '_months_div');

        if (show) {
            $div.slideDown(200);
            syncMonthFilterState(prefix);
        } else {
            $div.slideUp(200);
            getMonthFilterInputs(prefix).prop('checked', false);
            syncMonthFilterState(prefix);
        }
    }

    function syncMonthFilterState(prefix) {
        var $div = $('#' + prefix + '_months_div');

        $div.find('.month-input').each(function() {
            $(this).closest('.month-chip').toggleClass('month-chip-month-active', this.checked);
        });
        $div.find('.year-input').each(function() {
            $(this).closest('.month-chip').toggleClass('month-chip-year-active', this.checked);
        });

        var months = selectedMonths(prefix);
        var years = selectedYears(prefix);
        var summary = 'none';

        if (months.length) {
            summary = months.map(function(month) {
                return MONTH_NAMES[parseInt(month, 10)] || ('Month ' + month);
            }).join(', ');
        }

        $('#' + prefix + '_months_summary').text(summary);

        var yearHint = $('#' + prefix + '_months_div .month-filter-year-hint');
        if (yearHint.length) {
            yearHint.text(years.length ? ('Years: ' + years.join(', ')) : 'Every year');
        }
    }

    function selectedMonths(prefix) {
        return $('#' + prefix + '_months_div .month-input:checked')
            .map(function() { return this.value; }).get();
    }

    function selectedYears(prefix) {
        return $('#' + prefix + '_months_div .year-input:checked')
            .map(function() { return this.value; }).get();
    }

    // previewContacts() / confirmAndSend() live in partials/send_flow.blade.php (counts, confirmation, progress, resume)

    // Query Campaign Status via Elit Call API
    function checkCampaignStatus(silent) {
        var campaignId = $('#check_campaign_id').val();
        if (!campaignId) {
            if (!silent) Swal.fire('Input Required', 'Please enter a Campaign ID to check status.', 'warning');
            return;
        }

        var btn = $('#btn_check_status');
        if (!silent) {
            btn.html('<i class="fas fa-spinner fa-spin"></i>');
        }

        $.ajax({
            url: '{{ url("bulk-voice-campaign") }}/' + campaignId + '/status',
            method: 'GET',
            success: function(res) {
                btn.html('<i class="fas fa-search mr-1"></i> Query');
                if (res.success && res.data) {
                    var data = res.data;
                    var campaign = data.campaign || {};
                    var stats    = data.stats || {};

                    $('#res_campaign_title').text(campaign.title || ('Campaign #' + campaignId));

                    var st = (campaign.status || 'processing').toLowerCase();
                    var badgeHtml = '';
                    if (st === 'complete') {
                        badgeHtml = '<span class="pulse-indicator pulse-complete"></span><span class="badge bg-success text-white">Complete</span>';
                    } else if (st === 'failed') {
                        badgeHtml = '<span class="pulse-indicator pulse-failed"></span><span class="badge bg-danger text-white">Failed</span>';
                    } else {
                        badgeHtml = '<span class="pulse-indicator pulse-processing"></span><span class="badge bg-info text-white">Processing</span>';
                    }
                    $('#res_campaign_status').html(badgeHtml);

                    var total = parseInt(stats.total_calls || campaign.total || 0);
                    var ans   = parseInt(stats.answered_calls || 0);
                    var noAns = parseInt(stats.no_answer_calls || 0);
                    var fail  = parseInt(stats.failed_calls || 0) + parseInt(stats.rejected_calls || 0);

                    $('#res_total_calls').text(total);
                    $('#res_answered_calls').text(ans);
                    $('#res_no_answer_calls').text(noAns);
                    $('#res_failed_calls').text(fail);

                    if (total > 0) {
                        $('#prog_answered').css('width', (ans / total * 100) + '%');
                        $('#prog_no_answer').css('width', (noAns / total * 100) + '%');
                        $('#prog_failed').css('width', (fail / total * 100) + '%');
                    } else {
                        $('#prog_answered, #prog_no_answer, #prog_failed').css('width', '0%');
                    }

                    $('#campaign_status_result').slideDown(250);
                } else {
                    if (!silent) Swal.fire('Error', res.error ? JSON.stringify(res.error) : 'Unable to fetch status.', 'error');
                }
            },
            error: function(err) {
                btn.html('<i class="fas fa-search mr-1"></i> Query');
                if (!silent) {
                    var msg = err.responseJSON && err.responseJSON.error ? (err.responseJSON.error.detail || JSON.stringify(err.responseJSON.error)) : 'Failed to query campaign status.';
                    Swal.fire('Failed', msg, 'error');
                }
            }
        });
    }
</script>

@include('bulksms.partials.send_flow')

@if(session('voice_campaign_id'))
<script>
    $(document).ready(function() {
        var autoCampaignId = "{{ session('voice_campaign_id') }}";
        if (autoCampaignId) {
            // Activate Voice tab
            $('#voice-tab').tab('show');
            // Populate Campaign Tracker with the newly created Campaign ID
            $('#check_campaign_id').val(autoCampaignId);
            // Enable auto-refresh toggle (fetches status every 10s)
            $('#auto_refresh_toggle').prop('checked', true).trigger('change');
            // Fetch initial status immediately
            checkCampaignStatus();
            // Smooth scroll to the tracker widget
            $('html, body').animate({
                scrollTop: $('.tracker-card').offset().top - 30
            }, 400);
        }
    });
</script>
@endif
@endsection
