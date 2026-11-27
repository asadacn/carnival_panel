@extends('layouts.app')

@section('title', $item->name . ' · Inventory')

@section('content')
@php $q = fn ($v) => \App\Models\InventoryItem::qty($v); @endphp
<div class="ivh-page">
    <div class="cv-band">
        <div>
            <h1><i class="fas fa-box-open"></i> {{ $item->name }}</h1>
            <p>{{ $item->categoryLabel() }}@if ($item->sku) · {{ $item->sku }}@endif · in stock <b style="color:#fff">{{ $q($item->stock) }} {{ $item->unit }}</b>@if ($item->low_stock_at !== null) · warn at {{ $q($item->low_stock_at) }}@endif</p>
        </div>
        <a href="{{ route('inventory.index') }}" class="btn"><i class="fas fa-arrow-left"></i> Inventory</a>
    </div>

    <div class="ivh-card">
        <div class="ivh-wrap">
            <table class="ivh-table">
                <thead><tr><th>When</th><th>What</th><th class="r">Change</th><th class="r">Stock after</th><th>Ticket / client</th><th>Note</th><th>By</th></tr></thead>
                <tbody>
                    @forelse ($movements as $m)
                        <tr class="{{ isset($returned[$m->id]) ? 'is-undone' : '' }}">
                            <td><b>{{ $m->created_at->format('d M Y') }}</b><small>{{ $m->created_at->format('h:i A') }}</small></td>
                            <td><span class="ivh-type t-{{ $m->type }}">{{ $m->typeLabel() }}</span>@if (isset($returned[$m->id]))<small>returned later</small>@endif</td>
                            <td class="r num {{ $m->quantity >= 0 ? 'is-plus' : 'is-minus' }}">{{ $m->quantity >= 0 ? '+' : '−' }}{{ $q(abs($m->quantity)) }}</td>
                            <td class="r num">{{ $q($m->stock_after) }}</td>
                            <td>
                                @if ($m->ticket_id)<a href="{{ route('tickets.live', ['q' => '#' . $m->ticket_id, 'status' => 'all']) }}">Ticket #{{ $m->ticket_id }}</a>@endif
                                @if ($m->client)<small><a href="{{ route('clients.show', $m->client->id) }}">{{ $m->client->name }}</a></small>@endif
                                @if ($m->technician)<small>{{ $m->technician->name }}</small>@endif
                                @if (!$m->ticket_id && !$m->client)<span class="ivh-muted">—</span>@endif
                            </td>
                            <td>{{ $m->note ?: '—' }}@if ($m->unit_cost && $m->type === 'in')<small>৳{{ number_format($m->unit_cost, 2) }} per {{ $item->unit }}</small>@endif
                                @if (isset($investments[$m->id]))<small class="ivh-inv"><i class="fas fa-chart-line"></i> ৳{{ number_format($investments[$m->id]->amount) }} in Investments ({{ $investments[$m->id]->type }})</small>@endif</td>
                            <td><small>{{ $m->performed_by }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="ivh-muted" style="text-align:center;padding:30px">No movement yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="ivh-pages">{{ $movements->links() }}</div>
    </div>
</div>
<style>
.ivh-page{display:grid;gap:16px;padding-bottom:28px;color:#0F1B3D}
.ivh-card{background:#fff;border:1px solid #E6E8F1;border-radius:18px;overflow:hidden}
.ivh-wrap{overflow:auto}
.ivh-table{width:100%;border-collapse:collapse;font-size:14px;min-width:800px}
.ivh-table th{background:#F6F7FB;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#5A6482;padding:11px 14px;text-align:left;border-bottom:1px solid #E6E8F1}
.ivh-table td{padding:11px 14px;border-bottom:1px solid #F0F2F8;vertical-align:top}
.ivh-table td small{display:block;color:#8A92AD;font-size:12px}
.ivh-table .r{text-align:right}
.ivh-table .num{font:800 15px "Outfit",sans-serif;font-variant-numeric:tabular-nums}
.ivh-table .is-plus{color:#16A36A}.ivh-table .is-minus{color:#E0483F}
.ivh-table a{color:#1E6FD9;text-decoration:none}
.ivh-table tr.is-undone td{opacity:.55}
.ivh-type{font-size:12px;font-weight:800;border-radius:999px;padding:3px 9px;background:#EEF0F6;color:#13224F}
.ivh-type.t-in{background:#E3F6EC;color:#16A36A}.ivh-type.t-used{background:#FDECF4;color:#C21766}.ivh-type.t-returned{background:#E7F0FC;color:#1E6FD9}.ivh-type.t-adjust{background:#FEF1DF;color:#B45309}
.ivh-muted{color:#8A92AD}
.ivh-table small.ivh-inv{color:#16A36A;font-weight:700}
.ivh-pages{padding:10px 14px}
</style>
@endsection
