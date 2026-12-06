@extends('layouts.app')

@section('title', 'Inventory')

@section('content')
@php
    $q = fn ($v) => \App\Models\InventoryItem::qty($v);
    $money = fn ($v) => '৳' . number_format((float) $v, 0);
    $form = old('form');
    $catIcons = ['cable' => 'fa-ethernet', 'onu' => 'fa-hdd', 'router' => 'fa-wifi', 'connector' => 'fa-plug', 'splitter' => 'fa-project-diagram', 'tool' => 'fa-tools', 'other' => 'fa-box'];
@endphp
<div class="iv-page">

    <div class="cv-band">
        <div>
            <h1><i class="fas fa-boxes"></i> Inventory</h1>
            <p>Cable, ONU, router and other supplies. Stock goes down when a ticket uses them.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('tickets.live') }}" class="btn"><i class="fas fa-ticket-alt"></i> Tickets</a>
            <button type="button" class="btn btn-primary" data-open="dlg-item" data-mode="create"><i class="fas fa-plus"></i> Add item</button>
        </div>
    </div>

    @if (session('inventory_ok'))
        <div class="iv-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('inventory_ok') }}</div>
    @endif

    <div class="iv-kpis">
        <button type="button" class="iv-kpi is-on" data-filter="all" style="--c:#13224F;--bg:rgba(19,34,79,.08)">
            <span class="iv-kpi-ic"><i class="fas fa-boxes"></i></span><span class="iv-kpi-l">Items</span><b>{{ $stats['items'] }}</b>
        </button>
        <button type="button" class="iv-kpi" data-filter="low" style="--c:#E07B0B;--bg:rgba(247,147,30,.13)">
            <span class="iv-kpi-ic"><i class="fas fa-exclamation-triangle"></i></span><span class="iv-kpi-l">Running low</span><b>{{ $stats['low'] }}</b>
        </button>
        <button type="button" class="iv-kpi" data-filter="out" style="--c:#E0483F;--bg:rgba(224,72,63,.12)">
            <span class="iv-kpi-ic"><i class="fas fa-ban"></i></span><span class="iv-kpi-l">Out of stock</span><b>{{ $stats['out'] }}</b>
        </button>
        <div class="iv-kpi is-static" style="--c:#16A36A;--bg:rgba(22,163,106,.12)">
            <span class="iv-kpi-ic"><i class="fas fa-coins"></i></span><span class="iv-kpi-l">Stock value</span><b>{{ $money($stats['value']) }}</b>
        </div>
    </div>

    <div class="iv-grid">
        <section class="iv-card">
            <div class="iv-bar">
                <div class="iv-search"><i class="fas fa-search"></i><input type="search" id="iv-q" placeholder="Search item, code…" aria-label="Search items"></div>
                <div class="iv-cats" role="group" aria-label="Category">
                    <button type="button" class="is-on" data-cat="">All</button>
                    @foreach (\App\Models\InventoryItem::CATEGORIES as $k => $label)
                        @if ($items->where('category', $k)->count())
                            <button type="button" data-cat="{{ $k }}">{{ $label }}</button>
                        @endif
                    @endforeach
                </div>
            </div>

            @if ($items->isEmpty())
                <div class="iv-empty">
                    <span><i class="fas fa-boxes"></i></span>
                    <b>No items yet</b>
                    <p>Add the supplies you keep: drop cable (meter), ONU, router, patch cord, connector…</p>
                    <button type="button" class="btn btn-primary" data-open="dlg-item" data-mode="create"><i class="fas fa-plus"></i> Add the first item</button>
                </div>
            @else
                <div class="iv-list">
                    @foreach ($items as $it)
                        @php
                            $state = !$it->is_active ? 'off' : ($it->isOut() ? 'out' : ($it->isLow() ? 'low' : 'ok'));
                            $used = (float) ($usedThisMonth[$it->id] ?? 0);
                            $last = $lastMove[$it->id] ?? null;
                            $payload = json_encode(['id' => $it->id, 'name' => $it->name, 'category' => $it->category, 'unit' => $it->unit,
                                'low_stock_at' => $it->low_stock_at, 'unit_cost' => $it->unit_cost, 'sku' => $it->sku, 'note' => $it->note, 'stock' => $q($it->stock)]);
                        @endphp
                        <article class="iv-row is-{{ $state }}" data-cat="{{ $it->category }}" data-state="{{ $state }}"
                                 data-search="{{ mb_strtolower($it->name . ' ' . $it->sku . ' ' . $it->categoryLabel()) }}">
                            <span class="iv-ic"><i class="fas {{ $catIcons[$it->category] ?? 'fa-box' }}"></i></span>
                            <div class="iv-main">
                                <a href="{{ route('inventory.show', $it->id) }}" class="iv-name">{{ $it->name }}</a>
                                <small>
                                    {{ $it->categoryLabel() }}@if ($it->sku) · {{ $it->sku }}@endif
                                    @if ($it->unit_cost) · {{ $money($it->unit_cost) }}/{{ $it->unit }}@endif
                                    @if (!$it->is_active) · <b>hidden</b>@endif
                                </small>
                            </div>
                            <div class="iv-stock">
                                <b>{{ $q($it->stock) }}</b><span>{{ $it->unit }}</span>
                                @if ($state === 'out')<em class="iv-tag is-out">Out of stock</em>
                                @elseif ($state === 'low')<em class="iv-tag is-low">Low · alert at {{ $q($it->low_stock_at) }}</em>
                                @endif
                            </div>
                            <div class="iv-used">
                                <b>{{ $used > 0 ? $q($used) : '—' }}</b><span>used this month</span>
                                <small>{{ $last ? 'last change ' . \Carbon\Carbon::parse($last)->diffForHumans() : 'no movement yet' }}</small>
                            </div>
                            <div class="iv-acts">
                                <button type="button" class="iv-btn is-in" data-open="dlg-in" data-item="{{ $payload }}" title="Add stock"><i class="fas fa-plus"></i> Stock in</button>
                                <button type="button" class="iv-btn" data-open="dlg-count" data-item="{{ $payload }}" title="Correct after counting"><i class="fas fa-clipboard-check"></i> Count</button>
                                <div class="dropdown">
                                    <button type="button" class="iv-btn is-icon" data-bs-toggle="dropdown" aria-label="More for {{ $it->name }}"><i class="fas fa-ellipsis-v"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                                        <li><a class="dropdown-item" href="{{ route('inventory.show', $it->id) }}"><i class="fas fa-history me-2"></i>History</a></li>
                                        <li><button type="button" class="dropdown-item" data-open="dlg-item" data-mode="edit" data-item="{{ $payload }}"><i class="fas fa-pen me-2"></i>Edit</button></li>
                                        <li>
                                            <form method="POST" action="{{ route('inventory.toggle', $it->id) }}">@csrf
                                                <button type="submit" class="dropdown-item"><i class="fas {{ $it->is_active ? 'fa-eye-slash' : 'fa-eye' }} me-2"></i>{{ $it->is_active ? 'Hide from tickets' : 'Use again' }}</button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </article>
                    @endforeach
                    <div class="iv-none" id="iv-none" hidden>No item matches.</div>
                </div>
            @endif
        </section>

        <aside class="iv-card iv-feed">
            <h2>Latest movements</h2>
            @forelse ($recent as $m)
                <div class="iv-mv">
                    <span class="iv-mv-q {{ $m->quantity >= 0 ? 'is-plus' : 'is-minus' }}">{{ $m->quantity >= 0 ? '+' : '−' }}{{ $q(abs($m->quantity)) }}</span>
                    <div>
                        <b>{{ optional($m->item)->name ?? 'Item' }}</b>
                        <small>
                            {{ $m->typeLabel() }}
                            @if ($m->ticket_id) · <a href="{{ route('tickets.live', ['q' => '#' . $m->ticket_id, 'status' => 'all']) }}">ticket #{{ $m->ticket_id }}</a>@endif
                            @if ($m->client) · {{ $m->client->name }}@endif
                        </small>
                        <small class="iv-when">{{ $m->created_at->diffForHumans() }} · {{ $m->performed_by }}</small>
                    </div>
                </div>
            @empty
                <p class="iv-muted">Nothing yet. Stock in, counts and ticket use will show here.</p>
            @endforelse
        </aside>
    </div>
</div>

{{-- Add / edit item --}}
<dialog class="iv-dlg" id="dlg-item">
    <form method="POST" action="{{ route('inventory.store') }}" id="f-item">
        @csrf
        <input type="hidden" name="_method" value="POST" id="f-item-method">
        <input type="hidden" name="form" id="f-item-form" value="create">
        <h3 id="f-item-title">Add item</h3>
        @php $eb = $form && \Illuminate\Support\Str::startsWith($form, 'edit') ? $errors->edit : $errors->create; @endphp
        <div class="iv-f"><label for="i-name">Name</label><input id="i-name" name="name" required maxlength="120" value="{{ old('name') }}" placeholder="e.g. Drop cable 2 core">
            @if ($eb->has('name'))<span class="iv-err">{{ $eb->first('name') }}</span>@endif</div>
        <div class="iv-two">
            <div class="iv-f"><label for="i-cat">Category</label>
                <select id="i-cat" name="category">@foreach (\App\Models\InventoryItem::CATEGORIES as $k => $l)<option value="{{ $k }}" {{ old('category') === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach</select></div>
            <div class="iv-f"><label for="i-unit">Counted in</label>
                <select id="i-unit" name="unit">@foreach (\App\Models\InventoryItem::UNITS as $k => $l)<option value="{{ $k }}" {{ old('unit') === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach</select></div>
        </div>
        <div class="iv-two">
            <div class="iv-f" id="i-open-wrap"><label for="i-open">Stock now</label><input id="i-open" name="opening_stock" type="number" step="0.01" min="0" value="{{ old('opening_stock') }}" placeholder="0"></div>
            <div class="iv-f"><label for="i-low">Warn when stock is at</label><input id="i-low" name="low_stock_at" type="number" step="0.01" min="0" value="{{ old('low_stock_at') }}" placeholder="e.g. 5"></div>
        </div>
        <div class="iv-two">
            <div class="iv-f"><label for="i-cost">Price per unit (৳)</label><input id="i-cost" name="unit_cost" type="number" step="0.01" min="0" value="{{ old('unit_cost') }}" placeholder="optional"></div>
            <div class="iv-f"><label for="i-sku">Code / model</label><input id="i-sku" name="sku" maxlength="60" value="{{ old('sku') }}" placeholder="optional"></div>
        </div>
        <div class="iv-f"><label for="i-note">Note</label><input id="i-note" name="note" maxlength="500" value="{{ old('note') }}" placeholder="optional"></div>
        <label class="iv-check" id="i-inv-wrap" for="i-inv">
            <input type="checkbox" id="i-inv" name="add_investment" value="1" {{ old('add_investment') ? 'checked' : '' }}>
            <span><b>Add this stock's value to Investments</b><small>Stock now × price per unit. Leave it off if this stock is already in Investments.</small></span>
        </label>
        <div class="iv-foot"><button type="button" class="iv-btn" data-close>Cancel</button><button type="submit" class="iv-btn is-primary" id="f-item-submit">Add item</button></div>
    </form>
</dialog>

{{-- Stock in --}}
<dialog class="iv-dlg" id="dlg-in">
    <form method="POST" id="f-in">
        @csrf
        <input type="hidden" name="form" id="f-in-form">
        <h3>Stock in · <span data-name></span></h3>
        <p class="iv-sub">In stock now: <b data-stock></b></p>
        <div class="iv-two">
            <div class="iv-f"><label for="in-q">Quantity received</label><input id="in-q" name="quantity" type="number" step="0.01" min="0.01" required value="{{ old('quantity') }}"><small data-unit></small>
                @if ($errors->in->has('quantity'))<span class="iv-err">{{ $errors->in->first('quantity') }}</span>@endif</div>
            <div class="iv-f"><label for="in-c">Price per unit (৳)</label><input id="in-c" name="unit_cost" type="number" step="0.01" min="0" value="{{ old('unit_cost') }}" placeholder="optional"></div>
        </div>
        <div class="iv-f"><label for="in-n">Note</label><input id="in-n" name="note" maxlength="300" value="{{ old('note') }}" placeholder="e.g. bought from …, invoice no."></div>
        <label class="iv-check" for="in-inv">
            <input type="checkbox" id="in-inv" name="add_investment" value="1" {{ (old('form') && !old('add_investment')) ? '' : 'checked' }}>
            <span><b>Add to Investments</b><small>Quantity × price per unit is saved as an investment (<span data-invtype></span>). Untick for free or returned stock.</small></span>
        </label>
        @if ($errors->in->has('unit_cost'))<span class="iv-err">{{ $errors->in->first('unit_cost') }}</span>@endif
        <div class="iv-foot"><button type="button" class="iv-btn" data-close>Cancel</button><button type="submit" class="iv-btn is-primary"><i class="fas fa-plus"></i> Add to stock</button></div>
    </form>
</dialog>

{{-- Count --}}
<dialog class="iv-dlg" id="dlg-count">
    <form method="POST" id="f-count">
        @csrf
        <input type="hidden" name="form" id="f-count-form">
        <h3>Stock count · <span data-name></span></h3>
        <p class="iv-sub">The panel says <b data-stock></b>. Type what is really on the shelf; the difference is saved as a correction.</p>
        <div class="iv-f"><label for="ct-q">Counted</label><input id="ct-q" name="counted" type="number" step="0.01" min="0" required value="{{ old('counted') }}"><small data-unit></small>
            @if ($errors->count->has('counted'))<span class="iv-err">{{ $errors->count->first('counted') }}</span>@endif</div>
        <div class="iv-f"><label for="ct-n">Reason</label><input id="ct-n" name="note" maxlength="300" value="{{ old('note') }}" placeholder="e.g. monthly count, damaged, lost"></div>
        <div class="iv-foot"><button type="button" class="iv-btn" data-close>Cancel</button><button type="submit" class="iv-btn is-primary"><i class="fas fa-check"></i> Save count</button></div>
    </form>
</dialog>

<style>
.iv-page,.iv-dlg{--ink:#0F1B3D;--navy:#13224F;--muted:#5A6482;--line:#E6E8F1;--soft:#F6F7FB;--brand:#E5267B;--green:#16A36A;--red:#E0483F;--amber:#E07B0B;color:var(--ink)}
.iv-page{display:grid;gap:16px;padding-bottom:28px}
.iv-page h2{font:800 17px "Outfit",sans-serif;margin:0}
.iv-flash{background:#E8F7EF;color:#0E6B45;border:1px solid #BDE8D2;border-radius:12px;padding:12px 14px;font-weight:600}
.iv-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
@media (max-width:900px){.iv-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
.iv-kpi{display:grid;grid-template-columns:auto 1fr;grid-template-rows:auto auto;gap:2px 10px;align-items:center;text-align:left;background:#fff;border:1.5px solid var(--line);border-radius:16px;padding:12px 14px;cursor:pointer;transition:transform .3s cubic-bezier(.2,.7,.2,1),border-color .25s,box-shadow .3s}
.iv-kpi:not(.is-static):hover{transform:translateY(-3px);box-shadow:0 14px 28px -20px rgba(15,27,61,.4)}
.iv-kpi.is-static{cursor:default}
.iv-kpi.is-on{border-color:var(--c);box-shadow:0 0 0 3px var(--bg)}
.iv-kpi-ic{grid-row:span 2;width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--bg);color:var(--c)}
.iv-kpi-l{font-size:12px;font-weight:700;color:var(--muted)}
.iv-kpi b{font:800 22px/1.1 "Outfit",sans-serif}
.iv-grid{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:16px;align-items:start}
@media (max-width:1200px){.iv-grid{grid-template-columns:1fr}}
.iv-card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:14px}
.iv-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px}
.iv-search{position:relative;flex:1 1 240px}
.iv-search i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--brand)}
.iv-search input{width:100%;height:42px;border:1.5px solid var(--line);border-radius:12px;padding:0 12px 0 38px;background:var(--soft)}
.iv-search input:focus{outline:none;border-color:var(--brand);background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.12)}
.iv-cats{display:flex;flex-wrap:wrap;gap:6px}
.iv-cats button{border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px;font-size:13px;font-weight:700;color:var(--muted);cursor:pointer}
.iv-cats button.is-on{background:var(--navy);border-color:var(--navy);color:#fff}
.iv-list{display:grid;gap:8px}
.iv-row{display:grid;grid-template-columns:44px minmax(160px,1fr) 110px 130px auto;gap:12px;align-items:center;padding:10px 12px;border:1px solid var(--line);border-radius:14px;transition:background .2s,border-color .2s;position:relative}
.iv-row:hover{background:var(--soft)}
.iv-row.is-low{border-color:#F8D7A6}.iv-row.is-out{border-color:#F5C6C3;background:#FFFAFA}.iv-row.is-off{opacity:.55}
.iv-ic{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:#FDECF4;color:#C21766}
.iv-main{min-width:0;display:grid}
.iv-name{font-weight:800;color:var(--ink);text-decoration:none;line-height:1.3}
.iv-name:hover{color:var(--brand)}
.iv-main small{color:var(--muted);font-size:12.5px}
.iv-stock{display:grid}
.iv-stock b{font:800 22px/1 "Outfit",sans-serif;font-variant-numeric:tabular-nums}
.iv-stock span,.iv-used span{font-size:12px;color:var(--muted);font-weight:600}
.iv-tag{font-style:normal;font-size:11px;font-weight:800;border-radius:999px;padding:2px 8px;width:max-content;margin-top:3px}
.iv-tag.is-out{background:#FCE9E8;color:var(--red)}.iv-tag.is-low{background:#FEF1DF;color:var(--amber)}
.iv-used{display:grid}
.iv-used b{font:700 16px "Outfit",sans-serif}
.iv-used small{color:#8A92AD;font-size:11.5px}
.iv-acts{display:flex;gap:6px;align-items:center;justify-content:flex-end}
@media (max-width:900px){.iv-row{grid-template-columns:44px minmax(0,1fr) auto}.iv-used{display:none}.iv-acts{grid-column:1 / -1;justify-content:flex-start}}
.iv-btn{display:inline-flex;align-items:center;gap:6px;height:36px;padding:0 12px;border-radius:10px;border:1.5px solid var(--line);background:#fff;font-weight:700;font-size:13px;color:var(--ink);cursor:pointer;white-space:nowrap;transition:all .2s}
.iv-btn:hover{border-color:#B7BED6}
.iv-btn.is-icon{width:36px;padding:0;justify-content:center}
.iv-btn.is-in{background:#E8F7EF;border-color:#BDE8D2;color:var(--green)}
.iv-btn.is-in:hover{background:var(--green);color:#fff}
.iv-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff;height:42px;padding:0 16px}
.iv-none,.iv-muted{color:var(--muted);text-align:center;padding:14px}
.iv-empty{display:grid;justify-items:center;gap:8px;text-align:center;padding:34px 12px}
.iv-empty > span{width:56px;height:56px;border-radius:16px;display:grid;place-items:center;background:#FDECF4;color:var(--brand);font-size:22px}
.iv-empty p{margin:0;color:var(--muted)}
.iv-feed{display:grid;gap:10px;position:sticky;top:90px}
.iv-mv{display:flex;gap:10px;align-items:flex-start;border-bottom:1px solid #F0F2F8;padding-bottom:8px}
.iv-mv:last-child{border-bottom:0}
.iv-mv-q{min-width:58px;text-align:center;border-radius:10px;padding:5px 6px;font:800 14px "Outfit",sans-serif}
.iv-mv-q.is-plus{background:#E3F6EC;color:var(--green)}.iv-mv-q.is-minus{background:#FCE9E8;color:var(--red)}
.iv-mv b{display:block;font-size:13.5px}
.iv-mv small{display:block;color:var(--muted);font-size:12px}
.iv-mv a{color:#1E6FD9}
.iv-when{color:#8A92AD!important}
.iv-dlg{border:0;border-radius:20px;padding:0;width:min(520px,calc(100vw - 32px));box-shadow:0 30px 80px -24px rgba(15,27,61,.5)}
.iv-dlg::backdrop{background:rgba(15,27,61,.45);backdrop-filter:blur(2px)}
.iv-dlg form{display:grid;gap:12px;padding:22px}
.iv-dlg h3{font:800 19px "Outfit",sans-serif;margin:0;color:#0F1B3D}
.iv-sub{margin:-6px 0 0;color:#5A6482;font-size:14px}
.iv-f{display:grid;gap:6px}
.iv-f label{font-weight:700;font-size:13px;color:#334155;margin:0}
.iv-f input,.iv-f select{height:44px;border:1.5px solid #E6E8F1;border-radius:12px;padding:0 12px;background:#F6F7FB;font-size:15px;width:100%}
.iv-f input:focus,.iv-f select:focus{outline:none;border-color:#E5267B;background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.12)}
.iv-f small{color:#8A92AD;font-size:12px}
.iv-err{color:#E0483F;font-size:12.5px;font-weight:600}
.iv-two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media (max-width:520px){.iv-two{grid-template-columns:1fr}}
.iv-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}
.iv-check{display:flex;gap:10px;align-items:flex-start;background:#F6F7FB;border:1px solid #E6E8F1;border-radius:12px;padding:10px 12px;cursor:pointer;margin:0}
.iv-check input{width:18px;height:18px;margin-top:2px;accent-color:#E5267B;flex:0 0 auto}
.iv-check > span{display:grid;gap:2px;font-size:13.5px;color:#0F1B3D}
.iv-check small{color:#5A6482;font-size:12px}
</style>
@endsection

@section('scripts')
<script>
(function () {
    var base = @json(url('inventory'));
    var cat = '', state = 'all';
    function apply() {
        var term = (document.getElementById('iv-q') || { value: '' }).value.trim().toLowerCase(), shown = 0;
        document.querySelectorAll('.iv-row').forEach(function (r) {
            var ok = (!cat || r.dataset.cat === cat) && (state === 'all' || r.dataset.state === state) && (!term || r.dataset.search.indexOf(term) !== -1);
            r.hidden = !ok; if (ok) shown++;
        });
        var none = document.getElementById('iv-none'); if (none) none.hidden = shown > 0;
    }
    document.getElementById('iv-q')?.addEventListener('input', apply);
    document.querySelectorAll('.iv-cats button').forEach(function (b) {
        b.addEventListener('click', function () { cat = b.dataset.cat; document.querySelectorAll('.iv-cats button').forEach(function (x) { x.classList.toggle('is-on', x === b); }); apply(); });
    });
    document.querySelectorAll('.iv-kpi[data-filter]').forEach(function (b) {
        b.addEventListener('click', function () {
            state = (state === b.dataset.filter && state !== 'all') ? 'all' : b.dataset.filter;
            document.querySelectorAll('.iv-kpi[data-filter]').forEach(function (x) { x.classList.toggle('is-on', x.dataset.filter === state); });
            apply();
        });
    });

    function fill(dlg, it) {
        dlg.querySelectorAll('[data-name]').forEach(function (e) { e.textContent = it.name; });
        dlg.querySelectorAll('[data-stock]').forEach(function (e) { e.textContent = it.stock + ' ' + it.unit; });
        dlg.querySelectorAll('[data-unit]').forEach(function (e) { e.textContent = it.unit; });
    }
    function openDlg(id, it, mode, keepValues) {
        var dlg = document.getElementById(id);
        if (id === 'dlg-item') {
            var f = document.getElementById('f-item'), edit = mode === 'edit';
            if (!keepValues) f.reset();
            f.action = edit ? base + '/' + it.id : base;
            document.getElementById('f-item-method').value = edit ? 'PUT' : 'POST';
            document.getElementById('f-item-form').value = edit ? 'edit:' + it.id : 'create';
            document.getElementById('f-item-title').textContent = edit ? 'Edit ' + it.name : 'Add item';
            document.getElementById('f-item-submit').textContent = edit ? 'Save' : 'Add item';
            document.getElementById('i-open-wrap').hidden = edit;
            document.getElementById('i-open').disabled = edit;
            document.getElementById('i-inv-wrap').hidden = edit;
            if (edit && !keepValues) {
                ['name', 'category', 'unit', 'low_stock_at', 'unit_cost', 'sku', 'note'].forEach(function (k) {
                    var el = f.querySelector('[name="' + k + '"]'); if (el) el.value = it[k] == null ? '' : it[k];
                });
            }
        } else {
            var form = dlg.querySelector('form');
            if (!keepValues) form.reset();
            form.action = base + '/' + it.id + (id === 'dlg-in' ? '/stock-in' : '/adjust');
            form.querySelector('[name="form"]').value = (id === 'dlg-in' ? 'in:' : 'count:') + it.id + '|' + JSON.stringify(it);
            fill(dlg, it);
            var invTypes = @json(\App\Services\InventoryService::INVESTMENT_TYPES);
            dlg.querySelectorAll('[data-invtype]').forEach(function (e) { e.textContent = 'type ' + (invTypes[it.category] || 'Supplies'); });
            if (id === 'dlg-in' && !keepValues && it.unit_cost) { var c = dlg.querySelector('[name=unit_cost]'); if (c && !c.value) c.value = it.unit_cost; }
        }
        dlg.showModal();
        var first = dlg.querySelector('input:not([type=hidden])'); if (first) first.focus();
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-open]');
        if (b) { openDlg(b.dataset.open, b.dataset.item ? JSON.parse(b.dataset.item) : {}, b.dataset.mode); return; }
        if (e.target.closest('[data-close]')) e.target.closest('dialog').close();
    });
    document.querySelectorAll('.iv-dlg').forEach(function (d) { d.addEventListener('click', function (e) { if (e.target === d) d.close(); }); });

    // re-open the dialog that failed validation
    var failed = @json($errors->any() ? $form : null);
    if (failed) {
        if (failed === 'create') openDlg('dlg-item', {}, 'create', true);
        else if (failed.indexOf('edit:') === 0) openDlg('dlg-item', { id: failed.slice(5), name: document.getElementById('i-name').value }, 'edit', true);
        else if (failed.indexOf('in:') === 0 || failed.indexOf('count:') === 0) {
            var it = JSON.parse(failed.slice(failed.indexOf('|') + 1));
            openDlg(failed.indexOf('in:') === 0 ? 'dlg-in' : 'dlg-count', it, null, true);
        }
    }
})();
</script>
@endsection
