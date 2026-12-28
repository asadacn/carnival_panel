@extends('layouts.app')

@section('title')
    Roles & permissions
@endsection

@section('css')
@include('users.partials.styles')
<style>
    .rp-grid{display:grid;grid-template-columns:290px minmax(0,1fr);gap:20px;align-items:start}
    .rp-roles{display:grid;gap:10px}
    .rp-role{display:grid;grid-template-columns:auto minmax(0,1fr);gap:2px 12px;align-items:center;background:#fff;border:1.5px solid var(--line);border-radius:14px;padding:13px 14px;text-decoration:none;color:var(--ink);transition:border-color .2s,box-shadow .2s}
    .rp-role:hover{border-color:#94a3b8;color:var(--ink);text-decoration:none}
    .rp-role.is-on{border-color:var(--c);box-shadow:0 0 0 3px color-mix(in srgb,var(--c) 16%,transparent)}
    .rp-ic{width:38px;height:38px;border-radius:11px;display:grid;place-items:center;background:var(--c);color:#fff;font-weight:800;grid-row:span 2}
    .rp-role b{font-size:.95rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .rp-role small{color:var(--muted);font-size:.78rem}
    .rp-tag{font-size:.66rem;font-weight:800;border-radius:6px;padding:1px 6px;background:#eef2ff;color:#4338ca;margin-left:4px;vertical-align:1px}
    .rp-bar{grid-column:1 / -1;height:4px;border-radius:9px;background:#eef2f7;margin-top:9px;overflow:hidden}
    .rp-bar i{display:block;height:100%;background:var(--c);border-radius:9px}

    .rp-top{padding:18px;display:grid;gap:14px;border-bottom:1px solid var(--line)}
    .rp-fields{display:grid;grid-template-columns:minmax(0,220px) minmax(0,1fr);gap:12px}
    .rp-colors{display:flex;flex-wrap:wrap;gap:8px}
    .rp-colors label{margin:0;cursor:pointer;position:relative;width:30px;height:30px}
    .rp-colors input{position:absolute;opacity:0;inset:0;width:100%;height:100%;margin:0;cursor:pointer}
    .rp-colors span{display:block;width:30px;height:30px;border-radius:9px;background:var(--c)}
    .rp-colors input:checked + span{box-shadow:0 0 0 2px #fff,0 0 0 4px var(--c)}
    .rp-colors input:focus-visible + span{outline:2px solid var(--ink);outline-offset:5px}
    .rp-facts{display:flex;flex-wrap:wrap;gap:6px 18px;color:var(--muted);font-size:.84rem}
    .rp-facts b{color:var(--ink)}

    .rp-find{padding:12px 18px;border-bottom:1px solid var(--line)}
    .rp-find input{width:100%;height:42px;border:1.5px solid var(--line);border-radius:11px;padding:0 14px;font-size:.92rem;color:var(--ink);background:#fff}
    .rp-find input:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 4px rgba(229,38,123,.12)}
    .rp-group{border:0;margin:0;padding:0;border-bottom:1px solid var(--line);min-width:0}
    .rp-group:last-of-type{border-bottom:0}
    .rp-gh{display:flex;align-items:center;gap:10px;padding:14px 18px 6px}
    .rp-gh i{width:20px;text-align:center;color:var(--brand)}
    .rp-gh h3{font-size:.95rem;font-weight:800;margin:0;color:var(--ink)}
    .rp-gh .n{color:var(--muted);font-size:.8rem}
    .rp-all{margin-left:auto;border:0;background:none;color:var(--blue);font-weight:700;font-size:.8rem;cursor:pointer;padding:6px 0;min-height:34px}
    .rp-perm{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;align-items:center;padding:10px 18px 10px 48px;margin:0;cursor:pointer;font-weight:500;color:var(--ink);transition:background .15s}
    .rp-perm:last-child{padding-bottom:16px}
    .rp-perm:hover{background:var(--soft)}
    .rp-perm.is-locked{cursor:default}
    .rp-perm.is-changed{background:#fffbeb}
    .rp-perm .t{font-size:.92rem;line-height:1.4}
    .rp-perm .t small{display:block;color:var(--muted);font-size:.78rem}
    .rp-mark{display:inline-block;font-size:.67rem;font-weight:800;border-radius:6px;padding:1px 6px;background:#fff1f2;color:#be123c;margin-left:4px;white-space:nowrap}
    .rp-sw{position:relative;width:46px;height:26px;flex:0 0 auto}
    .rp-sw input{position:absolute;inset:0;width:100%;height:100%;opacity:0;margin:0;cursor:inherit}
    .rp-sw span{position:absolute;inset:0;border-radius:99px;background:#cbd5e1;transition:background .2s;pointer-events:none}
    .rp-sw span::after{content:"";position:absolute;width:20px;height:20px;border-radius:50%;background:#fff;top:3px;left:3px;box-shadow:0 1px 3px rgba(15,23,42,.35);transition:transform .2s}
    .rp-sw input:checked + span{background:var(--green)}
    .rp-sw input:checked + span::after{transform:translateX(20px)}
    .rp-sw input:disabled + span{opacity:.45}
    .rp-sw input:focus-visible + span{outline:3px solid rgba(37,99,235,.45);outline-offset:2px}

    .rp-save{position:sticky;bottom:0;z-index:5;display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:13px 18px;background:#fff;border-top:1px solid var(--line);border-radius:0 0 16px 16px}
    .rp-save .msg{margin-right:auto;font-size:.88rem;color:var(--muted)}
    .rp-save.is-dirty{box-shadow:0 -10px 24px -16px rgba(15,23,42,.4)}
    .rp-save.is-dirty .msg{color:#92400e;font-weight:700}
    .rp-card{overflow:visible}
    .rp-people{display:flex;flex-wrap:wrap;gap:6px}
    .rp-people span{background:var(--soft);border:1px solid var(--line);border-radius:999px;padding:3px 11px;font-size:.8rem;font-weight:600}
    .rp-more{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:14px;color:var(--muted);font-size:.84rem}
    .rp-more form{margin:0}
    @media (max-width:1100px){
        .rp-grid{grid-template-columns:minmax(0,1fr)}
        .rp-roles{display:flex;overflow-x:auto;padding:4px 4px 8px;margin:-4px;scroll-snap-type:x proximity}
        .rp-role{flex:0 0 215px;scroll-snap-align:start}
    }
    @media (max-width:767px){
        .rp-fields{grid-template-columns:minmax(0,1fr)}
        .rp-perm{padding-left:18px}
        .rp-find input{font-size:16px}
        body.has-m-nav .rp-save{bottom:calc(60px + env(safe-area-inset-bottom,0px))}
        .rp-save:not(.is-dirty){display:none}
        .rp-save .msg{flex-basis:100%}
        .rp-save .us-btn{flex:1;justify-content:center}
    }
</style>
@endsection

@section('content')
@php
    $role = $roles[$selected];
    $isAdmin = $selected === \App\Support\Roles::ADMIN;
    $isCustom = \App\Support\Roles::isCustom($selected);
    $isChanged = \App\Support\Roles::isChanged($selected);
    $total = count($permissions);
    $people = $members->get($selected, collect());
    $canEdit = $ready && !$isAdmin;
    $failedCreate = $errors->any() && old('_form') === 'role-create';
    $failedEdit = $errors->any() && !$failedCreate;
    $value = fn ($field) => $failedEdit ? old($field) : ($role[$field] ?? '');
    $homeLabels = [
        'dashboard' => 'Dashboard', 'due-bills.index' => 'Due bills', 'clients.index' => 'Clients', 'tech.tickets' => 'My tickets', 'collection.mine' => 'My collection',
        'tickets.live' => 'Tickets', 'hotspot.hub' => 'Hotspot', 'office-expenses.index' => 'Daily expenses', 'inventory.index' => 'Inventory',
        'employees.index' => 'Employees', 'due-bills.report' => 'Billing report', 'sms_log' => 'SMS log', 'mikrotik.index' => 'Router',
        'packages.index' => 'Packages', 'investments.index' => 'Investments', 'isp-settings.index' => 'ISP settings', 'profile.show' => 'My profile',
    ];
@endphp
<div class="container-fluid py-4 us-page">
    <div class="us-head">
        <div>
            <h1><i class="fas fa-user-shield"></i> Users & roles</h1>
            <p>Pick a role, then switch on what its people may do.</p>
        </div>
        <button type="button" class="us-btn is-primary" id="rp-new" {{ $ready ? '' : 'disabled' }}><i class="fas fa-plus"></i> New role</button>
    </div>

    @include('users.partials.tabs')

    @unless ($ready)
        <div class="us-flash warn"><i class="fas fa-database"></i>
            <span>Roles can be seen but not changed yet. Run <code>php artisan migrate</code> to turn editing on.</span>
        </div>
    @endunless
    @if (session('success'))<div class="us-flash ok" role="status"><i class="fas fa-check-circle"></i>{{ session('success') }}</div>@endif
    @if (session('error'))<div class="us-flash bad" role="alert"><i class="fas fa-exclamation-circle"></i>{{ session('error') }}</div>@endif
    @if ($failedEdit)<div class="us-flash bad" role="alert"><i class="fas fa-exclamation-circle"></i>{{ $errors->first() }}</div>@endif

    <div class="rp-grid">
        <nav class="rp-roles" aria-label="Roles">
            @foreach ($roles as $key => $r)
                @php
                    $has = collect($matrix)->filter(fn ($m) => $m[$key])->count();
                    $n = $members->get($key, collect())->count();
                @endphp
                <a class="rp-role {{ $key === $selected ? 'is-on' : '' }}" style="--c:{{ $r['color'] }}" href="{{ route('users.roles.index', ['role' => $key]) }}" @if ($key === $selected) aria-current="true" @endif>
                    <span class="rp-ic" aria-hidden="true">{{ mb_strtoupper(mb_substr($r['label'], 0, 1)) }}</span>
                    <b>{{ $r['label'] }}</b>
                    <small>{{ $n }} {{ $n === 1 ? 'person' : 'people' }} · {{ $has }} of {{ $total }}
                        @if (\App\Support\Roles::isCustom($key))<span class="rp-tag">CUSTOM</span>@elseif (\App\Support\Roles::isChanged($key))<span class="rp-tag">CHANGED</span>@endif
                    </small>
                    <span class="rp-bar" aria-hidden="true"><i style="width:{{ round($has / max(1, $total) * 100) }}%"></i></span>
                </a>
            @endforeach
        </nav>

        <div>
            <form method="POST" class="us-card rp-card" id="rp-form" action="{{ route('users.roles.update', $selected) }}">
                @csrf
                @method('PUT')
                <div class="rp-top">
                    @if ($isAdmin)
                        <div>
                            <h2 class="h5 fw-bold mb-1">{{ $role['label'] }}</h2>
                            <span class="text-muted">{{ $role['description'] }} Admins always have every permission, so nobody can lock the panel by mistake.</span>
                        </div>
                    @else
                        <div class="rp-fields">
                            <div class="us-f">
                                <label for="rp-label">Role name</label>
                                <input id="rp-label" name="label" maxlength="40" required value="{{ $value('label') }}" {{ $canEdit ? '' : 'disabled' }}>
                            </div>
                            <div class="us-f">
                                <label for="rp-desc">Description</label>
                                <input id="rp-desc" name="description" maxlength="255" value="{{ $value('description') }}" placeholder="What these people do" {{ $canEdit ? '' : 'disabled' }}>
                            </div>
                        </div>
                        <div class="rp-colors" role="radiogroup" aria-label="Colour">
                            @foreach (collect($colors)->push($role['color'])->unique(fn ($c) => strtoupper($c)) as $c)
                                <label style="--c:{{ $c }}"><input type="radio" name="color" value="{{ $c }}" aria-label="Colour {{ $c }}" {{ strtoupper($c) === strtoupper($value('color')) ? 'checked' : '' }} {{ $canEdit ? '' : 'disabled' }}><span></span></label>
                            @endforeach
                        </div>
                    @endif
                    <div class="rp-facts">
                        <span>Opens on <b>{{ $homeLabels[$home] ?? $home }}</b></span>
                        @if ($changedAt)<span>Last changed {{ $changedAt->diffForHumans() }}@if ($changedBy) by <b>{{ $changedBy }}</b>@endif</span>@endif
                    </div>
                    @if ($people->isNotEmpty())
                        <div class="rp-people">@foreach ($people->take(12) as $u)<span>{{ $u->name }}</span>@endforeach @if ($people->count() > 12)<span>+{{ $people->count() - 12 }}</span>@endif</div>
                    @endif
                </div>

                <div class="rp-find"><input type="search" id="rp-find" placeholder="Find a permission, e.g. bill, SMS, delete" aria-label="Find a permission" autocomplete="off"></div>

                @foreach ($groups as $g)
                    <fieldset class="rp-group">
                        <div class="rp-gh">
                            <i class="fas {{ $g['icon'] }}" aria-hidden="true"></i><h3>{{ $g['label'] }}</h3><span class="n" data-count></span>
                            @if ($canEdit)<button type="button" class="rp-all" data-all></button>@endif
                        </div>
                        @foreach ($g['permissions'] as $key)
                            @php
                                $perm = $permissions[$key];
                                $on = $matrix[$key][$selected];
                                $checked = $failedEdit && empty($perm['locked']) ? in_array($key, (array) old('permissions'), true) : $on;
                                $fixed = !$canEdit || !empty($perm['locked']);
                                $needs = collect($perm['needs'] ?? [])->map(fn ($n) => $permissions[$n]['label'])->implode(', ');
                            @endphp
                            <label class="rp-perm {{ $fixed ? 'is-locked' : '' }}">
                                <span class="t">{{ $perm['label'] }}@if (!empty($perm['sensitive']))<span class="rp-mark">Sensitive</span>@endif
                                    @if (!empty($perm['locked']) && !$isAdmin)<small><i class="fas fa-lock"></i> {{ $perm['locked'] }}</small>
                                    @elseif ($needs && !$isAdmin)<small>Also needs: {{ $needs }}</small>@endif
                                </span>
                                <span class="rp-sw"><input type="checkbox" role="switch" name="permissions[]" value="{{ $key }}" data-saved="{{ $on ? 1 : 0 }}" data-needs="{{ implode(' ', $perm['needs'] ?? []) }}" {{ $checked ? 'checked' : '' }} {{ $fixed ? 'disabled' : '' }}><span></span></span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                <div class="us-empty" id="rp-none" hidden>No permission matches that.</div>

                @if ($canEdit)
                    <div class="rp-save" id="rp-save">
                        <span class="msg" role="status">No changes yet</span>
                        <button type="button" class="us-btn" id="rp-undo" disabled>Undo</button>
                        <button type="submit" class="us-btn is-primary" id="rp-submit" disabled><i class="fas fa-check"></i> Save role</button>
                    </div>
                @endif
            </form>

            @if ($canEdit && ($isCustom || $isChanged))
                <div class="rp-more">
                    @if ($isCustom)
                        <form method="POST" action="{{ route('users.roles.destroy', $selected) }}" data-sure="Click again to delete">
                            @csrf @method('DELETE')
                            <button type="submit" class="us-btn is-sm is-danger" {{ $people->isNotEmpty() ? 'disabled' : '' }}><i class="fas fa-trash"></i> Delete role</button>
                        </form>
                        @if ($people->isNotEmpty())<span>People still have this role. Give them another one on the Users tab before deleting it.</span>@endif
                    @else
                        <form method="POST" action="{{ route('users.roles.reset', $selected) }}" data-sure="Click again to go back">
                            @csrf
                            <button type="submit" class="us-btn is-sm"><i class="fas fa-undo"></i> Back to default</button>
                        </form>
                        <span>Removes every change made to this role.</span>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <dialog class="us-dialog" id="rp-dialog">
        <form method="POST" action="{{ route('users.roles.store') }}">
            @csrf
            <input type="hidden" name="_form" value="role-create">
            <h3>New role</h3>
            <p class="sub">Name it, then choose its permissions on the next screen.</p>
            <div class="us-f">
                <label for="rn-label">Role name</label>
                <input id="rn-label" name="label" maxlength="40" required value="{{ $failedCreate ? old('label') : '' }}" placeholder="e.g. Bill collector">
                @if ($failedCreate)<span class="err">{{ $errors->first() }}</span>@endif
            </div>
            <div class="us-f">
                <label for="rn-desc">Description <small>(optional)</small></label>
                <input id="rn-desc" name="description" maxlength="255" value="{{ $failedCreate ? old('description') : '' }}" placeholder="What these people do">
            </div>
            <div class="us-f">
                <label for="rn-copy">Start with</label>
                <select id="rn-copy" name="copy_from">
                    <option value="">Nothing switched on</option>
                    @foreach ($roles as $key => $r)
                        @if ($key !== \App\Support\Roles::ADMIN)<option value="{{ $key }}" {{ $failedCreate && old('copy_from') === $key ? 'selected' : '' }}>Same as {{ $r['label'] }}</option>@endif
                    @endforeach
                </select>
            </div>
            <div class="us-f">
                <label>Colour</label>
                <div class="rp-colors" role="radiogroup" aria-label="Colour">
                    @foreach ($colors as $c)
                        <label style="--c:{{ $c }}"><input type="radio" name="color" value="{{ $c }}" aria-label="Colour {{ $c }}" {{ ($failedCreate ? old('color') : $colors[4]) === $c ? 'checked' : '' }}><span></span></label>
                    @endforeach
                </div>
            </div>
            <div class="us-foot">
                <button type="button" class="us-btn" data-close>Cancel</button>
                <button type="submit" class="us-btn is-primary">Make role</button>
            </div>
        </form>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('rp-form');
    if (!form) return;
    var boxes = Array.prototype.slice.call(form.querySelectorAll('.rp-perm input'));
    var fields = Array.prototype.slice.call(form.querySelectorAll('#rp-label, #rp-desc, [name="color"]'));
    var save = document.getElementById('rp-save'), submit = document.getElementById('rp-submit'), undo = document.getElementById('rp-undo');
    var byKey = {}, sending = false;
    boxes.forEach(function (b) { byKey[b.value] = b; });

    // what the server has, not what a failed save left in the boxes
    var saved = @json(['label' => $role['label'], 'description' => $role['description'] ?? '', 'color' => strtoupper($role['color'])]);
    function fieldChanged(f) {
        if (f.type === 'radio') return f.checked && f.value.toUpperCase() !== saved.color;
        return f.value.trim() !== saved[f.name];
    }
    function needs(b) { return b.dataset.needs ? b.dataset.needs.split(' ') : []; }

    // On: also switches on what it cannot work without. Off: also switches off what depends on it.
    function set(b, on) {
        if (b.disabled) return;
        b.checked = on;
        if (on) needs(b).forEach(function (k) { if (byKey[k] && !byKey[k].checked) set(byKey[k], true); });
        else boxes.forEach(function (o) { if (o.checked && needs(o).indexOf(b.value) !== -1) set(o, false); });
    }

    function paint() {
        var changes = 0;
        boxes.forEach(function (b) {
            var c = !b.disabled && b.checked !== (b.dataset.saved === '1');
            b.closest('.rp-perm').classList.toggle('is-changed', c);
            if (c) changes++;
        });
        changes += fields.filter(fieldChanged).length;
        form.querySelectorAll('.rp-group').forEach(function (g) {
            var all = Array.prototype.slice.call(g.querySelectorAll('input')), free = all.filter(function (b) { return !b.disabled; });
            g.querySelector('[data-count]').textContent = all.filter(function (b) { return b.checked; }).length + ' of ' + all.length;
            var btn = g.querySelector('[data-all]');
            if (btn) btn.textContent = free.every(function (b) { return b.checked; }) ? 'Switch all off' : 'Switch all on';
        });
        if (save) {
            save.classList.toggle('is-dirty', changes > 0);
            save.querySelector('.msg').textContent = changes ? changes + (changes === 1 ? ' change' : ' changes') + ' not saved' : 'No changes yet';
            submit.disabled = undo.disabled = !changes;
        }
        return changes;
    }

    form.addEventListener('change', function (e) {
        if (e.target.closest('.rp-perm')) set(e.target, e.target.checked);
        paint();
    });
    form.addEventListener('input', paint);
    form.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-all]');
        if (!btn) return;
        var free = Array.prototype.slice.call(btn.closest('.rp-group').querySelectorAll('input:not(:disabled)'));
        var on = !free.every(function (b) { return b.checked; });
        free.forEach(function (b) { set(b, on); });
        paint();
    });
    if (undo) undo.addEventListener('click', function () {
        boxes.forEach(function (b) { if (!b.disabled) b.checked = b.dataset.saved === '1'; });
        fields.forEach(function (f) { if (f.type === 'radio') f.checked = f.value.toUpperCase() === saved.color; else f.value = saved[f.name]; });
        paint();
    });
    form.addEventListener('submit', function () { sending = true; });
    window.addEventListener('beforeunload', function (e) { if (!sending && save && paint()) { e.preventDefault(); e.returnValue = ''; } });

    document.getElementById('rp-find').addEventListener('input', function () {
        var q = this.value.trim().toLowerCase(), any = false;
        form.querySelectorAll('.rp-group').forEach(function (g) {
            var inTitle = g.querySelector('h3').textContent.toLowerCase().indexOf(q) !== -1, shown = 0;
            g.querySelectorAll('.rp-perm').forEach(function (p) {
                var hit = !q || inTitle || p.querySelector('.t').textContent.toLowerCase().indexOf(q) !== -1;
                p.style.display = hit ? '' : 'none';
                if (hit) shown++;
            });
            g.hidden = !shown;
            any = any || shown > 0;
        });
        document.getElementById('rp-none').hidden = any;
    });
    document.getElementById('rp-find').addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    // delete / back to default ask first
    document.querySelectorAll('form[data-sure]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var b = f.querySelector('button');
            if (b.dataset.armed) { sending = true; return; }
            e.preventDefault();
            var html = b.innerHTML;
            b.dataset.armed = '1';
            b.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + f.dataset.sure;
            setTimeout(function () { delete b.dataset.armed; b.innerHTML = html; }, 4000);
        });
    });

    var dlg = document.getElementById('rp-dialog');
    document.getElementById('rp-new').addEventListener('click', function () { dlg.showModal(); document.getElementById('rn-label').focus(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg || e.target.closest('[data-close]')) dlg.close(); });
    dlg.querySelector('form').addEventListener('submit', function () { sending = true; });
    @if ($failedCreate) dlg.showModal(); @endif

    // the chosen role is in view in the sideways list on a phone
    var on = document.querySelector('.rp-role.is-on'), list = on && on.parentElement;
    if (list && list.scrollWidth > list.clientWidth) list.scrollLeft = on.offsetLeft - list.offsetLeft - 12;
    paint();
})();
</script>
@endpush
