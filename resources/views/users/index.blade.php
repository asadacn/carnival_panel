@extends('layouts.app')

@section('title')
    Users & roles
@endsection

@section('css')
<style>
    /* Scoped under .us-page: the layout's global .btn / table rules would otherwise win. */
    .us-page{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--soft:#f8fafc;--blue:#2563eb;--red:#dc2626;--green:#16a34a;--brand:#E5267B;color:var(--ink)}
    .us-page *{box-sizing:border-box}
    .us-head{display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end;margin-bottom:22px}
    .us-head h1{font-size:1.6rem;font-weight:800;margin:0;display:flex;align-items:center;gap:10px;color:var(--ink)}
    .us-head h1 i{color:var(--brand)}
    .us-head p{margin:4px 0 0;color:var(--muted)}
    .us-btn{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 16px;border-radius:11px;border:1.5px solid var(--line);background:#fff;color:var(--ink);font-weight:700;font-size:.9rem;cursor:pointer;text-decoration:none;transition:all .2s}
    .us-btn:hover{border-color:#94a3b8;color:var(--ink);text-decoration:none}
    .us-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 8px 18px -10px rgba(229,38,123,.8)}
    .us-btn.is-primary:hover{background:#c21766;border-color:#c21766;color:#fff}
    .us-btn.is-sm{height:34px;padding:0 11px;font-size:.8rem;border-radius:9px}
    .us-btn.is-danger{color:var(--red);border-color:#fecaca}
    .us-btn.is-danger:hover{background:#fef2f2}
    .us-btn.is-good{color:var(--green);border-color:#bbf7d0}
    .us-btn.is-good:hover{background:#f0fdf4}
    .us-btn[disabled]{opacity:.45;cursor:not-allowed}

    .us-flash{border-radius:12px;padding:12px 16px;margin-bottom:16px;font-weight:600;display:flex;gap:10px;align-items:center}
    .us-flash.ok{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
    .us-flash.bad{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
    .us-flash.warn{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
    .us-flash code{background:rgba(0,0,0,.06);padding:2px 6px;border-radius:6px}

    .us-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
    .us-chip{border-radius:999px;padding:7px 14px;font-size:.84rem;font-weight:700;background:#fff;border:1px solid var(--line);color:#475569;cursor:pointer;display:inline-flex;gap:8px;align-items:center}
    .us-chip:hover{border-color:#94a3b8}
    .us-chip .n{background:var(--soft);border-radius:999px;padding:1px 8px;font-size:.75rem}
    .us-chip.is-on{background:var(--ink);border-color:var(--ink);color:#fff}
    .us-chip.is-on .n{background:rgba(255,255,255,.2)}
    .us-chip .dot{width:8px;height:8px;border-radius:50%}

    .us-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:20px;align-items:start}
    @media (max-width:1500px){.us-grid{grid-template-columns:1fr}}
    .us-card{background:#fff;border:1px solid var(--line);border-radius:16px;overflow:hidden}
    .us-card-h{padding:16px 18px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:10px}
    .us-card-h h2{font-size:1.02rem;font-weight:800;margin:0;color:var(--ink)}
    .us-card-h span{color:var(--muted);font-size:.82rem}

    .us-list{display:grid}
    .us-row{display:grid;grid-template-columns:minmax(0,1fr) 140px auto;gap:14px;align-items:center;padding:14px 18px;border-bottom:1px solid var(--line);transition:background .2s}
    .us-row:last-child{border-bottom:0}
    .us-row:hover{background:var(--soft)}
    .us-row.is-off{opacity:.6}
    .us-who{display:flex;gap:12px;align-items:center;min-width:0}
    .us-av{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;color:#fff;font-weight:800;flex:0 0 auto;font-size:.95rem}
    .us-who b{display:block;font-size:.95rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .us-who small{display:block;color:var(--muted);font-size:.8rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .us-you{font-size:.68rem;font-weight:800;background:#eef2ff;color:#4338ca;border-radius:6px;padding:1px 6px;margin-left:6px;vertical-align:2px}
    .us-role{display:grid;gap:3px}
    .us-badge{display:inline-flex;align-items:center;gap:6px;font-size:.78rem;font-weight:800;border-radius:999px;padding:4px 10px;width:max-content}
    .us-badge::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
    .us-role small{color:var(--muted);font-size:.74rem}
    .us-act{display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap}
    @media (max-width:900px){.us-row{grid-template-columns:minmax(0,1fr) auto}.us-act{grid-column:1 / -1;justify-content:flex-start}}
    @media (max-width:520px){.us-row{grid-template-columns:1fr}}
    .us-empty{padding:40px 18px;text-align:center;color:var(--muted)}

    .us-matrix{overflow-x:auto}
    .us-matrix table{width:100%;border-collapse:collapse;font-size:.84rem;min-width:420px}
    .us-matrix th,.us-matrix td{padding:9px 12px;border-bottom:1px solid var(--line);text-align:center}
    .us-matrix th{font-size:.74rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);background:var(--soft);position:sticky;top:0}
    .us-matrix td:first-child,.us-matrix th:first-child{text-align:left}
    .us-matrix tr:last-child td{border-bottom:0}
    .us-yes{color:var(--green);font-size:1rem}
    .us-no{color:#cbd5e1}
    .us-roles{display:grid;gap:10px;padding:16px 18px;border-bottom:1px solid var(--line)}
    .us-roles div{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;align-items:start;font-size:.84rem;color:#475569}

    /* dialogs */
    .us-dialog{border:0;border-radius:18px;padding:0;width:min(460px,calc(100vw - 32px));box-shadow:0 30px 80px -20px rgba(15,23,42,.45)}
    .us-dialog::backdrop{background:rgba(15,23,42,.45);backdrop-filter:blur(2px)}
    .us-dialog form{display:grid;gap:14px;padding:22px}
    .us-dialog h3{font-size:1.15rem;font-weight:800;margin:0;color:var(--ink)}
    .us-dialog p.sub{margin:-8px 0 0;color:var(--muted);font-size:.86rem}
    .us-f{display:grid;gap:6px}
    .us-f label{font-weight:700;font-size:.82rem;color:#334155;margin:0}
    .us-f input,.us-f select{height:44px;border:1.5px solid var(--line);border-radius:11px;padding:0 12px;font-size:.95rem;width:100%;color:var(--ink);background:#fff}
    .us-f select:focus,.us-f input:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 4px rgba(229,38,123,.12)}
    .us-f .err{color:var(--red);font-size:.8rem}
    .us-f small{color:var(--muted);font-size:.78rem}
    .us-two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    @media (max-width:520px){.us-two{grid-template-columns:1fr}}
    .us-pick{display:grid;gap:8px}
    .us-pick label{display:grid;grid-template-columns:auto 1fr;gap:2px 10px;align-items:center;border:1.5px solid var(--line);border-radius:12px;padding:10px 12px;cursor:pointer;font-weight:700;font-size:.9rem;margin:0;transition:border-color .2s,background .2s}
    .us-pick label small{grid-column:2;font-weight:500;color:var(--muted);font-size:.78rem;line-height:1.35}
    .us-pick input{accent-color:var(--brand);width:16px;height:16px;margin:0}
    .us-pick label:has(input:checked){border-color:var(--brand);background:#fdf2f8}
    .us-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}
    .us-gen{border:0;background:none;color:var(--blue);font-weight:700;font-size:.8rem;cursor:pointer;padding:0;justify-self:start}
</style>
@endsection

@section('content')
@php
    $colors = collect($roles)->map(fn ($r) => $r['color'] ?? '#64748b');
    $old = old('_form');
@endphp
<div class="container-fluid py-4 us-page">
    <div class="us-head">
        <div>
            <h1><i class="fas fa-user-shield"></i> Users & roles</h1>
            <p>Who can sign in to the panel, and what each role is allowed to do.</p>
        </div>
        <button type="button" class="us-btn is-primary" data-open="create" {{ $ready ? '' : 'disabled' }}><i class="fas fa-user-plus"></i> New user</button>
    </div>

    @unless ($ready)
        <div class="us-flash warn"><i class="fas fa-database"></i>
            <span>The users table has no role column yet, so everyone is treated as Admin. Run <code>php artisan migrate</code> to turn roles on.</span>
        </div>
    @endunless
    @if (session('success'))<div class="us-flash ok" role="status"><i class="fas fa-check-circle"></i>{{ session('success') }}</div>@endif
    @if (session('error'))<div class="us-flash bad" role="alert"><i class="fas fa-exclamation-circle"></i>{{ session('error') }}</div>@endif

    <div class="us-grid">
        <section class="us-card">
            <div class="us-card-h">
                <h2>Panel users</h2>
                <span>{{ $counts['all'] }} {{ \Illuminate\Support\Str::plural('account', $counts['all']) }}</span>
            </div>
            <div style="padding:14px 18px 0">
                <div class="us-chips" role="group" aria-label="Filter by role">
                    <button type="button" class="us-chip is-on" data-filter="all">All <span class="n">{{ $counts['all'] }}</span></button>
                    @foreach ($roles as $key => $role)
                        <button type="button" class="us-chip" data-filter="{{ $key }}"><span class="dot" style="background:{{ $role['color'] }}"></span>{{ $role['label'] }} <span class="n">{{ $counts[$key] }}</span></button>
                    @endforeach
                    @if ($counts['off'] > 0)
                        <button type="button" class="us-chip" data-filter="off">Turned off <span class="n">{{ $counts['off'] }}</span></button>
                    @endif
                </div>
            </div>
            <div class="us-list">
                @forelse ($users as $u)
                    @php
                        $role = $u->panelRole();
                        $active = \App\Support\Roles::isActive($u);
                        $isMe = $u->is($me);
                        $initials = collect(preg_split('/\s+/', trim($u->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                    @endphp
                    <div class="us-row {{ $active ? '' : 'is-off' }}" data-role="{{ $role }}" data-off="{{ $active ? 0 : 1 }}">
                        <div class="us-who">
                            <span class="us-av" style="background:{{ $colors[$role] ?? '#64748b' }}">{{ $initials ?: '?' }}</span>
                            <div style="min-width:0">
                                <b>{{ $u->name }} @if ($isMe)<span class="us-you">YOU</span>@endif</b>
                                <small>{{ $u->email }}@if ($u->phone) · {{ $u->phone }}@endif</small>
                            </div>
                        </div>
                        <div class="us-role">
                            <span class="us-badge" style="color:{{ $colors[$role] ?? '#64748b' }};background:{{ ($colors[$role] ?? '#64748b') }}1a">{{ \App\Support\Roles::label($role) }}</span>
                            <small>
                                @if (!$active) Turned off
                                @elseif ($u->last_login_at) Last in {{ $u->last_login_at->diffForHumans() }}
                                @else Never signed in
                                @endif
                            </small>
                        </div>
                        <div class="us-act">
                            <button type="button" class="us-btn is-sm" data-open="edit" {{ $ready ? '' : 'disabled' }}
                                    data-user="{{ json_encode(['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'role' => $role, 'technician_id' => $u->technician_id ?? null]) }}"><i class="fas fa-pen"></i> Edit</button>
                            <button type="button" class="us-btn is-sm" data-open="password" data-id="{{ $u->id }}" data-user="{{ json_encode(['id' => $u->id, 'name' => $u->name]) }}"><i class="fas fa-key"></i> Password</button>
                            @unless ($isMe)
                                <form method="POST" action="{{ route('users.toggle', $u->id) }}" style="margin:0">
                                    @csrf
                                    <button type="submit" class="us-btn is-sm {{ $active ? 'is-danger' : 'is-good' }}" {{ $ready ? '' : 'disabled' }}>
                                        <i class="fas {{ $active ? 'fa-user-slash' : 'fa-user-check' }}"></i> {{ $active ? 'Turn off' : 'Turn on' }}
                                    </button>
                                </form>
                            @endunless
                        </div>
                    </div>
                @empty
                    <div class="us-empty">No users yet.</div>
                @endforelse
            </div>
        </section>

        <section class="us-card">
            <div class="us-card-h"><h2>What each role can do</h2></div>
            <div class="us-roles">
                @foreach ($roles as $key => $role)
                    <div><span class="us-badge" style="color:{{ $role['color'] }};background:{{ $role['color'] }}1a">{{ $role['label'] }}</span><span>{{ $role['description'] }}</span></div>
                @endforeach
            </div>
            <div class="us-matrix">
                <table>
                    <thead>
                        <tr><th>Permission</th>@foreach ($roles as $role)<th>{{ $role['label'] }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @foreach ($permissions as $key => $perm)
                            <tr>
                                <td>{{ $perm['label'] }}</td>
                                @foreach ($roles as $rk => $role)
                                    <td>@if ($matrix[$key][$rk])<i class="fas fa-check-circle us-yes" aria-label="Yes"></i>@else<span class="us-no" aria-label="No">—</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- New / edit user --}}
    <dialog class="us-dialog" id="dlg-user">
        <form method="POST" id="user-form" action="{{ route('users.store') }}">
            @csrf
            <input type="hidden" name="_method" id="user-method" value="POST">
            <input type="hidden" name="_form" id="user-formkey" value="create">
            <h3 id="user-title">New user</h3>
            <p class="sub" id="user-sub">They sign in with this email and password.</p>
            <div class="us-f">
                <label for="u-name">Full name</label>
                <input id="u-name" name="name" required maxlength="255" value="{{ old('name') }}">
                @error('name')<span class="err">{{ $message }}</span>@enderror
            </div>
            <div class="us-two">
                <div class="us-f">
                    <label for="u-email">Email</label>
                    <input id="u-email" type="email" name="email" required maxlength="255" value="{{ old('email') }}">
                    @error('email')<span class="err">{{ $message }}</span>@enderror
                </div>
                <div class="us-f">
                    <label for="u-phone">Phone <small>(optional)</small></label>
                    <input id="u-phone" name="phone" maxlength="20" value="{{ old('phone') }}" placeholder="017XXXXXXXX">
                </div>
            </div>
            <div class="us-f">
                <label>Role</label>
                <div class="us-pick">
                    @foreach ($roles as $key => $role)
                        <label for="u-role-{{ $key }}"><input type="radio" name="role" id="u-role-{{ $key }}" value="{{ $key }}" {{ old('role', config('roles.default')) === $key ? 'checked' : '' }}>{{ $role['label'] }}<small>{{ $role['description'] }}</small></label>
                    @endforeach
                </div>
                @error('role')<span class="err">{{ $message }}</span>@enderror
            </div>
            @if ($techLinkReady)
                <div class="us-f" id="u-tech-wrap" {{ old('role') === 'technician' ? '' : 'hidden' }}>
                    <label for="u-tech">Which technician is this?</label>
                    <select id="u-tech" name="technician_id">
                        <option value="">Pick a technician…</option>
                        @foreach ($technicians as $t)
                            <option value="{{ $t->id }}" {{ (string) old('technician_id') === (string) $t->id ? 'selected' : '' }}>{{ $t->name }} · {{ $t->phone }}{{ $t->status === 'active' ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                    <small>On their phone they see only this technician's tickets.</small>
                    @error('technician_id')<span class="err">{{ $message }}</span>@enderror
                </div>
            @endif
            <div class="us-f" id="u-pass-wrap">
                <label for="u-pass">Password</label>
                <input id="u-pass" type="text" name="password" minlength="8" maxlength="100" autocomplete="new-password">
                <button type="button" class="us-gen" data-gen="u-pass">Make a strong password</button>
                <small>At least 8 characters. Share it with the person privately.</small>
                @error('password')<span class="err">{{ $message }}</span>@enderror
            </div>
            <div class="us-foot">
                <button type="button" class="us-btn" data-close>Cancel</button>
                <button type="submit" class="us-btn is-primary" id="user-submit">Create user</button>
            </div>
        </form>
    </dialog>

    {{-- Password --}}
    <dialog class="us-dialog" id="dlg-pass">
        <form method="POST" id="pass-form" action="">
            @csrf
            <input type="hidden" name="_form" id="pass-formkey" value="">
            <h3>Set a new password</h3>
            <p class="sub" id="pass-sub"></p>
            <div class="us-f">
                <label for="p-pass">New password</label>
                <input id="p-pass" type="text" name="password" required minlength="8" maxlength="100" autocomplete="new-password">
                <button type="button" class="us-gen" data-gen="p-pass">Make a strong password</button>
                <small>They will be signed out of "remember me" on other devices.</small>
                @error('password')<span class="err">{{ $message }}</span>@enderror
            </div>
            <div class="us-foot">
                <button type="button" class="us-btn" data-close>Cancel</button>
                <button type="submit" class="us-btn is-primary">Save password</button>
            </div>
        </form>
    </dialog>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var page = document.querySelector('.us-page');
    if (!page) return;
    var urls = {
        store: @json(route('users.store')),
        update: @json(url('users')) + '/',
    };
    var dlgUser = document.getElementById('dlg-user'), dlgPass = document.getElementById('dlg-pass');

    // "Which technician" only for the Technician role
    function syncTech() {
        var wrap = document.getElementById('u-tech-wrap');
        if (!wrap) return;
        var picked = document.querySelector('#user-form input[name="role"]:checked');
        var on = picked && picked.value === 'technician';
        wrap.hidden = !on;
        document.getElementById('u-tech').required = on;
    }
    document.getElementById('user-form').addEventListener('change', function (e) {
        if (e.target.name === 'role') syncTech();
    });

    function openUser(mode, u) {
        var f = document.getElementById('user-form');
        var edit = mode === 'edit';
        f.action = edit ? urls.update + u.id : urls.store;
        document.getElementById('user-method').value = edit ? 'PUT' : 'POST';
        document.getElementById('user-formkey').value = edit ? 'edit:' + u.id : 'create';
        document.getElementById('user-title').textContent = edit ? 'Edit ' + u.name : 'New user';
        document.getElementById('user-sub').textContent = edit ? 'Change details or role. Use "Password" to set a new password.' : 'They sign in with this email and password.';
        document.getElementById('user-submit').textContent = edit ? 'Save changes' : 'Create user';
        document.getElementById('u-pass-wrap').hidden = edit;
        document.getElementById('u-pass').required = !edit;
        if (u) {
            document.getElementById('u-name').value = u.name || '';
            document.getElementById('u-email').value = u.email || '';
            document.getElementById('u-phone').value = u.phone || '';
            var r = document.getElementById('u-role-' + u.role); if (r) r.checked = true;
            var ts = document.getElementById('u-tech'); if (ts) ts.value = u.technician_id || '';
        }
        syncTech();
        dlgUser.showModal();
        document.getElementById('u-name').focus();
    }
    function openPass(u) {
        document.getElementById('pass-form').action = urls.update + u.id + '/password';
        document.getElementById('pass-formkey').value = 'password:' + u.id;
        document.getElementById('pass-sub').textContent = 'For ' + u.name + '.';
        dlgPass.showModal();
        document.getElementById('p-pass').focus();
    }

    page.addEventListener('click', function (e) {
        var b = e.target.closest('[data-open]');
        if (b) {
            var u = b.dataset.user ? JSON.parse(b.dataset.user) : null;
            if (b.dataset.open === 'create') {
                document.getElementById('user-form').reset();
                openUser('create', null);
            } else if (b.dataset.open === 'edit') {
                openUser('edit', u);
            } else {
                document.getElementById('pass-form').reset();
                openPass(u);
            }
            return;
        }
        if (e.target.closest('[data-close]')) {
            e.target.closest('dialog').close();
            return;
        }
        var g = e.target.closest('[data-gen]');
        if (g) {
            var chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789', out = '';
            var arr = new Uint32Array(12); (window.crypto || window.msCrypto).getRandomValues(arr);
            arr.forEach(function (n) { out += chars[n % chars.length]; });
            document.getElementById(g.dataset.gen).value = out;
            return;
        }
        var c = e.target.closest('[data-filter]');
        if (c) {
            page.querySelectorAll('[data-filter]').forEach(function (x) { x.classList.toggle('is-on', x === c); });
            var f = c.dataset.filter;
            page.querySelectorAll('.us-row').forEach(function (r) {
                r.hidden = !(f === 'all' || (f === 'off' ? r.dataset.off === '1' : r.dataset.role === f));
            });
        }
    });
    // click on the backdrop closes the dialog
    [dlgUser, dlgPass].forEach(function (d) {
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
    });

    // Turning someone off asks first
    page.querySelectorAll('form[action*="/toggle"]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var btn = f.querySelector('button');
            if (btn.classList.contains('is-danger') && !btn.dataset.sure) {
                e.preventDefault();
                btn.dataset.sure = '1';
                btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Click again to turn off';
                setTimeout(function () { delete btn.dataset.sure; btn.innerHTML = '<i class="fas fa-user-slash"></i> Turn off'; }, 4000);
            }
        });
    });

    // Re-open the dialog that failed validation
    var failed = @json($errors->any() ? $old : null);
    if (failed) {
        if (failed === 'create') openUser('create', null);
        else if (failed.indexOf('edit:') === 0) {
            var id = failed.slice(5);
            openUser('edit', { id: id, name: document.getElementById('u-name').value, email: document.getElementById('u-email').value, phone: document.getElementById('u-phone').value, role: @json(old('role')) });
        } else if (failed.indexOf('password:') === 0) {
            var row = page.querySelector('[data-open="password"][data-id="' + failed.slice(9) + '"]');
            if (row) openPass(JSON.parse(row.dataset.user));
        }
    }
})();
</script>
@endpush
