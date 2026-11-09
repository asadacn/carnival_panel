{{--
    Advance (অগ্রিম) and security deposit (জামানত) balances of one client, with the action buttons.
    Needs: $client, $walletReady, $walletBalances, $walletDues
--}}
@if($walletReady)
<style>
    .wallet-card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:16px 18px; display:flex; gap:14px; align-items:center; flex-wrap:wrap; box-shadow:0 1px 3px rgba(15,23,42,.05); height:100%; }
    .wallet-card .wallet-ico { width:46px; height:46px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.15rem; flex:0 0 auto; }
    .wallet-card .wallet-label { font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:#64748b; display:block; }
    .wallet-card .wallet-amount { font-size:1.55rem; font-weight:800; line-height:1.15; color:#0f172a; display:block; }
    .wallet-card .wallet-hint { font-size:.78rem; color:#64748b; display:block; }
    .wallet-card .wallet-actions { margin-left:auto; display:flex; gap:6px; flex-wrap:wrap; }
    .wallet-card .btn-wallet { border-radius:9px; font-weight:600; font-size:.8rem; padding:6px 12px; }
</style>

<div class="row g-3 mb-4" id="walletCards">
    <div class="col-md-6">
        <div class="wallet-card" style="border-top:3px solid #0ea5e9;">
            <div class="wallet-ico" style="background:#e0f2fe;color:#0284c7;"><i class="fas fa-piggy-bank"></i></div>
            <div>
                <span class="wallet-label">Advance (অগ্রিম)</span>
                <span class="wallet-amount">৳{{ number_format($walletBalances['advance'], 2) }}</span>
                <span class="wallet-hint">Prepaid · used automatically on the next bills</span>
            </div>
            <div class="wallet-actions">
                <button type="button" class="btn btn-wallet btn-success"
                        onclick='walletReceive({{ $client->id }}, @json($client->name), "advance")'>
                    <i class="fas fa-plus me-1"></i>Receive
                </button>
                @if($walletBalances['advance'] > 0)
                    @if($walletDues > 0)
                    <button type="button" class="btn btn-wallet btn-info text-white" onclick="walletApplyAdvance({{ $client->id }})">
                        <i class="fas fa-file-invoice me-1"></i>Adjust to dues
                    </button>
                    @endif
                    <button type="button" class="btn btn-wallet btn-outline-danger"
                            onclick='walletRefund({{ $client->id }}, @json($client->name), "advance")'>
                        <i class="fas fa-undo me-1"></i>Refund
                    </button>
                @endif
            </div>
            @if($walletBalances['advance'] > 0 && $walletDues > 0)
                <div class="w-100 small text-warning-emphasis" style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:6px 10px;">
                    <i class="fas fa-exclamation-triangle me-1"></i>
                    This client has advance <b>and</b> unpaid dues of ৳{{ number_format($walletDues, 2) }} — use “Adjust to dues”.
                </div>
            @endif
        </div>
    </div>

    <div class="col-md-6">
        <div class="wallet-card" style="border-top:3px solid #f59e0b;">
            <div class="wallet-ico" style="background:#fef3c7;color:#d97706;"><i class="fas fa-shield-alt"></i></div>
            <div>
                <span class="wallet-label">Security Deposit (জামানত)</span>
                <span class="wallet-amount">৳{{ number_format($walletBalances['deposit'], 2) }}</span>
                <span class="wallet-hint">Refundable · not income · settled when the connection closes</span>
            </div>
            <div class="wallet-actions">
                <button type="button" class="btn btn-wallet btn-success"
                        onclick='walletReceive({{ $client->id }}, @json($client->name), "deposit")'>
                    <i class="fas fa-plus me-1"></i>Receive
                </button>
                @if($walletBalances['deposit'] > 0)
                    <button type="button" class="btn btn-wallet btn-warning text-white"
                            onclick='walletSettleDeposit({{ $client->id }}, @json($client->name))'>
                        <i class="fas fa-handshake me-1"></i>Settle / Refund
                    </button>
                @endif
            </div>
            @if($walletBalances['deposit'] > 0 && $client->closed_at)
                <div class="w-100 small" style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:6px 10px;">
                    <i class="fas fa-user-slash me-1"></i>
                    This client is closed — settle the deposit once the ONU / cable is returned.
                </div>
            @endif
        </div>
    </div>
</div>
@endif
