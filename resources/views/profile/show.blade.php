@extends('layouts.app')

@section('title', 'My profile')

@section('content')
@php
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $roleColor = $roleDef['color'] ?? '#E5267B';
    $d = $errors->details;
    $p = $errors->password;
@endphp

<section class="section pf-page">

    {{-- ── Header ──────────────────────────────────────────────── --}}
    <div class="pf-hero">
        <span class="pf-glow" aria-hidden="true"></span>
        <div class="pf-who">
            <span class="pf-av" style="--rc:{{ $roleColor }}">{{ $initials }}</span>
            <div class="pf-id">
                <span class="pf-eyebrow"><i></i>My profile · আমার প্রোফাইল</span>
                <h1>{{ $user->name }}</h1>
                <div class="pf-meta">
                    <span class="pf-role" style="--rc:{{ $roleColor }}"><i class="fas fa-user-shield"></i>{{ $roleDef['label'] ?? ucfirst($role) }}</span>
                    <span><i class="far fa-envelope"></i>{{ $user->email }}</span>
                    @if ($hasPhone && $user->phone)<span><i class="fas fa-phone-alt"></i>{{ $user->phone }}</span>@endif
                </div>
            </div>
        </div>
        <div class="pf-facts">
            <div><small>Member since</small><b>{{ optional($user->created_at)->format('d M Y') ?? '—' }}</b></div>
            <div><small>Last sign-in</small><b>{{ $user->last_login_at ? $user->last_login_at->diffForHumans() : 'This session' }}</b></div>
            <div><small>Language</small><b>{{ ($user->locale ?? app()->getLocale()) === 'bn' ? 'বাংলা' : 'English' }}</b></div>
        </div>
    </div>

    <div class="pf-grid">
        {{-- ── Details ─────────────────────────────────────────── --}}
        <form class="pf-card" method="POST" action="{{ route('profile.update') }}" id="details" novalidate>
            @csrf
            @method('PUT')
            <div class="pf-card-h">
                <span class="pf-ic is-brand"><i class="fas fa-id-card"></i></span>
                <div>
                    <h2>Your details</h2>
                    <p>How your name appears on bills, tickets and the activity log.</p>
                </div>
            </div>

            @if (session('profile_saved'))
                <div class="pf-ok" role="status"><i class="fas fa-check-circle"></i>{{ session('profile_saved') }}</div>
            @endif

            <div class="pf-f">
                <label for="pf-name">Full name</label>
                <div class="pf-in"><i class="far fa-user"></i>
                    <input id="pf-name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" required autocomplete="name" class="{{ $d->has('name') ? 'is-bad' : '' }}">
                </div>
                @if ($d->has('name'))<span class="pf-err">{{ $d->first('name') }}</span>@endif
            </div>

            <div class="pf-two">
                <div class="pf-f">
                    <label for="pf-email">Email <small>(used to sign in)</small></label>
                    <div class="pf-in"><i class="far fa-envelope"></i>
                        <input id="pf-email" type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" required autocomplete="email" class="{{ $d->has('email') ? 'is-bad' : '' }}">
                    </div>
                    @if ($d->has('email'))<span class="pf-err">{{ $d->first('email') }}</span>@endif
                </div>
                @if ($hasPhone)
                    <div class="pf-f">
                        <label for="pf-phone">Phone <small>(optional)</small></label>
                        <div class="pf-in"><i class="fas fa-phone-alt"></i>
                            <input id="pf-phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" placeholder="017XXXXXXXX" autocomplete="tel" class="{{ $d->has('phone') ? 'is-bad' : '' }}">
                        </div>
                        @if ($d->has('phone'))<span class="pf-err">{{ $d->first('phone') }}</span>@endif
                    </div>
                @endif
            </div>

            <div class="pf-f">
                <label>Panel language</label>
                @php $loc = old('locale', $user->locale ?: app()->getLocale()); @endphp
                <div class="pf-seg" role="radiogroup" aria-label="Panel language">
                    <input type="radio" name="locale" id="pf-loc-en" value="en" {{ $loc === 'en' ? 'checked' : '' }}><label for="pf-loc-en">English</label>
                    <input type="radio" name="locale" id="pf-loc-bn" value="bn" {{ $loc === 'bn' ? 'checked' : '' }}><label for="pf-loc-bn" class="bn">বাংলা</label>
                </div>
            </div>

            <div class="pf-foot">
                <span class="pf-dirty" id="pf-dirty" hidden><i class="fas fa-circle"></i> Unsaved changes</span>
                <button type="submit" class="pf-btn is-primary" id="pf-save"><span class="pf-spin"></span><i class="fas fa-check"></i> Save details</button>
            </div>
        </form>

        {{-- ── Password ─────────────────────────────────────────── --}}
        <form class="pf-card" method="POST" action="{{ route('profile.password') }}" id="password" novalidate>
            @csrf
            @method('PUT')
            <div class="pf-card-h">
                <span class="pf-ic is-navy"><i class="fas fa-lock"></i></span>
                <div>
                    <h2>Password</h2>
                    <p>Use at least 8 characters. Other devices that stayed signed in will be signed out.</p>
                </div>
            </div>

            @if (session('password_saved'))
                <div class="pf-ok" role="status"><i class="fas fa-check-circle"></i>{{ session('password_saved') }}</div>
            @endif

            <div class="pf-f">
                <label for="pf-cur">Current password</label>
                <div class="pf-in"><i class="fas fa-key"></i>
                    <input id="pf-cur" type="password" name="current_password" required autocomplete="current-password" class="{{ $p->has('current_password') ? 'is-bad' : '' }}">
                    <button type="button" class="pf-eye" data-eye="pf-cur" aria-label="Show password"><i class="far fa-eye"></i></button>
                </div>
                @if ($p->has('current_password'))<span class="pf-err">{{ $p->first('current_password') }}</span>@endif
            </div>
            <div class="pf-f">
                <label for="pf-new">New password</label>
                <div class="pf-in"><i class="fas fa-lock"></i>
                    <input id="pf-new" type="password" name="password" required minlength="8" autocomplete="new-password" class="{{ $p->has('password') ? 'is-bad' : '' }}">
                    <button type="button" class="pf-eye" data-eye="pf-new" aria-label="Show password"><i class="far fa-eye"></i></button>
                </div>
                <div class="pf-meter" aria-hidden="true"><span id="pf-meter-bar"></span></div>
                <span class="pf-hint" id="pf-meter-text">Mix letters, numbers and a symbol for a strong password.</span>
                @if ($p->has('password'))<span class="pf-err">{{ $p->first('password') }}</span>@endif
            </div>
            <div class="pf-f">
                <label for="pf-conf">Type the new password again</label>
                <div class="pf-in"><i class="fas fa-lock"></i>
                    <input id="pf-conf" type="password" name="password_confirmation" required autocomplete="new-password">
                    <button type="button" class="pf-eye" data-eye="pf-conf" aria-label="Show password"><i class="far fa-eye"></i></button>
                </div>
                <span class="pf-hint" id="pf-match" hidden></span>
            </div>

            <div class="pf-foot">
                <span></span>
                <button type="submit" class="pf-btn is-navy"><span class="pf-spin"></span><i class="fas fa-shield-alt"></i> Change password</button>
            </div>
        </form>

        {{-- ── Access ───────────────────────────────────────────── --}}
        <div class="pf-card pf-span">
            <div class="pf-card-h">
                <span class="pf-ic" style="background:{{ $roleColor }}1a;color:{{ $roleColor }}"><i class="fas fa-user-shield"></i></span>
                <div>
                    <h2>What you can do as {{ $roleDef['label'] ?? ucfirst($role) }}</h2>
                    <p>{{ $roleDef['description'] ?? '' }} An admin can change your role on the Users page.</p>
                </div>
            </div>
            <ul class="pf-perms">
                @foreach ($allowed as $label)
                    <li><i class="fas fa-check"></i>{{ $label }}</li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<style>
    .pf-page{--ink:#0F1B3D;--navy:#13224F;--muted:#5A6482;--line:#E6E8F1;--soft:#F6F7FB;--brand:#E5267B;--brand-d:#C21766;--green:#16A36A;--red:#E0483F;
        display:grid;gap:18px;padding-bottom:28px;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink)}
    .pf-page h1,.pf-page h2{font-family:"Outfit","Hind Siliguri",system-ui,sans-serif;letter-spacing:-.01em;margin:0}
    @media (prefers-reduced-motion:reduce){.pf-page *{animation:none!important;transition:none!important}}

    .pf-hero{position:relative;overflow:hidden;background:var(--navy);border-radius:22px;padding:26px 28px;color:#fff;display:flex;flex-wrap:wrap;gap:20px;justify-content:space-between;align-items:center;animation:pfUp .5s cubic-bezier(.2,.7,.2,1) both}
    .pf-glow{position:absolute;inset:0;pointer-events:none;background:radial-gradient(420px 240px at 0% 0%,rgba(229,38,123,.42),transparent 70%),radial-gradient(380px 220px at 85% 150%,rgba(247,147,30,.32),transparent 70%)}
    .pf-who{position:relative;display:flex;gap:18px;align-items:center;min-width:0}
    .pf-av{width:76px;height:76px;border-radius:22px;display:grid;place-items:center;font:800 28px "Outfit",sans-serif;color:#fff;background:linear-gradient(135deg,var(--rc),#13224F);box-shadow:0 0 0 4px rgba(255,255,255,.14),0 18px 34px -16px rgba(0,0,0,.6);flex:0 0 auto}
    .pf-id{display:grid;gap:6px;min-width:0}
    .pf-eyebrow{display:inline-flex;align-items:center;gap:10px;font-weight:700;font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:#FFC93C}
    .pf-eyebrow i{width:7px;height:7px;border-radius:50%;background:#FF5FA2;box-shadow:11px 0 0 #F7931E,22px 0 0 #FFC93C;margin-right:22px}
    .pf-hero h1{color:#fff;font-size:clamp(24px,2.6vw,34px);font-weight:800;word-break:break-word}
    .pf-meta{display:flex;flex-wrap:wrap;gap:8px 16px;color:#C9D0E8;font-size:14px;align-items:center}
    .pf-meta i{margin-right:6px;color:#8C96BD}
    .pf-role{display:inline-flex;align-items:center;font-weight:800;font-size:12.5px;padding:4px 11px;border-radius:999px;background:var(--rc);color:#fff}
    .pf-role i{color:#fff!important}
    .pf-facts{position:relative;display:flex;gap:10px;flex-wrap:wrap}
    .pf-facts div{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);border-radius:14px;padding:10px 14px;display:grid;gap:2px;min-width:130px}
    .pf-facts small{color:#AEB6D3;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
    .pf-facts b{color:#fff;font-size:14.5px}

    .pf-grid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:18px;align-items:start}
    .pf-span{grid-column:1 / -1}
    @media (max-width:1100px){.pf-grid{grid-template-columns:1fr}}
    .pf-card{background:#fff;border:1px solid var(--line);border-radius:20px;padding:20px 22px;display:grid;gap:16px;scroll-margin-top:90px;transition:box-shadow .3s,border-color .3s;animation:pfUp .5s .08s cubic-bezier(.2,.7,.2,1) both}
    .pf-card:focus-within{border-color:#F8C6DD;box-shadow:0 18px 40px -26px rgba(229,38,123,.55)}
    .pf-card:target{border-color:var(--brand);box-shadow:0 0 0 4px rgba(229,38,123,.12)}
    .pf-card-h{display:flex;gap:14px;align-items:flex-start}
    .pf-card-h h2{font-size:18px;font-weight:700}
    .pf-card-h p{margin:3px 0 0;color:var(--muted);font-size:13.5px}
    .pf-ic{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;flex:0 0 auto;font-size:16px}
    .pf-ic.is-brand{background:#FDECF4;color:var(--brand-d)}
    .pf-ic.is-navy{background:#E8EBF5;color:var(--navy)}

    .pf-f{display:grid;gap:7px}
    .pf-f > label{font-weight:700;font-size:13.5px;color:#334155;margin:0}
    .pf-f > label small{font-weight:500;color:var(--muted)}
    .pf-two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    @media (max-width:640px){.pf-two{grid-template-columns:1fr}}
    .pf-in{position:relative}
    .pf-in > i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#9AA2BD;font-size:14px;pointer-events:none;transition:color .2s}
    .pf-in input{width:100%;height:46px;border:1.5px solid var(--line);border-radius:12px;background:var(--soft);padding:0 44px 0 40px;font:500 15px "Plus Jakarta Sans",sans-serif;color:var(--ink);transition:border-color .2s,box-shadow .2s,background .2s}
    .pf-in input:hover{border-color:#CDD2E3}
    .pf-in input:focus{outline:none;background:#fff;border-color:var(--brand);box-shadow:0 0 0 4px rgba(229,38,123,.12)}
    .pf-in:focus-within > i{color:var(--brand)}
    .pf-in input.is-bad{border-color:var(--red);background:#fff}
    .pf-eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);width:34px;height:34px;border:0;border-radius:9px;background:transparent;color:#7A83A3;display:grid;place-items:center;cursor:pointer}
    .pf-eye:hover{background:var(--line);color:var(--ink)}
    .pf-err{color:var(--red);font-size:13px;font-weight:600}
    .pf-hint{color:var(--muted);font-size:12.5px}
    .pf-hint.is-good{color:var(--green);font-weight:700}.pf-hint.is-bad{color:var(--red);font-weight:700}
    .pf-meter{height:6px;border-radius:999px;background:var(--line);overflow:hidden}
    .pf-meter span{display:block;height:100%;width:0;border-radius:inherit;background:var(--red);transition:width .35s cubic-bezier(.2,.7,.2,1),background .35s}

    .pf-seg{display:inline-flex;padding:4px;border-radius:999px;background:var(--soft);border:1px solid var(--line);width:max-content}
    .pf-seg input{position:absolute;opacity:0;pointer-events:none}
    .pf-seg label{padding:8px 18px;border-radius:999px;font-weight:700;font-size:14px;color:var(--muted);cursor:pointer;margin:0;transition:background .25s,color .25s}
    .pf-seg label.bn{font-family:"Hind Siliguri",sans-serif}
    .pf-seg input:checked + label{background:var(--navy);color:#fff}
    .pf-seg input:focus-visible + label{outline:3px solid rgba(229,38,123,.35);outline-offset:2px}

    .pf-foot{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding-top:4px}
    .pf-dirty{color:#E07B0B;font-size:13px;font-weight:700;display:inline-flex;align-items:center;gap:7px}
    .pf-dirty i{font-size:7px}
    .pf-btn{position:relative;display:inline-flex;align-items:center;gap:8px;height:46px;padding:0 20px;border-radius:12px;border:0;font:700 14.5px "Plus Jakarta Sans",sans-serif;color:#fff;cursor:pointer;transition:background .25s,transform .3s cubic-bezier(.2,.7,.2,1),box-shadow .3s}
    .pf-btn:hover{transform:translateY(-2px)}
    .pf-btn.is-primary{background:var(--brand);box-shadow:0 12px 24px -12px rgba(229,38,123,.9)}
    .pf-btn.is-primary:hover{background:var(--brand-d)}
    .pf-btn.is-navy{background:var(--navy);box-shadow:0 12px 24px -12px rgba(19,34,79,.8)}
    .pf-btn.is-navy:hover{background:#0a1638}
    .pf-spin{display:none;width:16px;height:16px;border-radius:50%;border:2.5px solid rgba(255,255,255,.4);border-top-color:#fff;animation:pfSpin .7s linear infinite}
    .pf-btn.is-busy{pointer-events:none;opacity:.9}
    .pf-btn.is-busy .pf-spin{display:inline-block}
    .pf-btn.is-busy > i{display:none}
    .pf-ok{display:flex;gap:10px;align-items:center;background:#E8F7EF;color:#0E6B45;border:1px solid #BDE8D2;border-radius:12px;padding:11px 14px;font-weight:600;font-size:14px;animation:pfUp .4s both}

    .pf-perms{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px}
    .pf-perms li{display:flex;gap:10px;align-items:flex-start;background:var(--soft);border-radius:12px;padding:10px 12px;font-size:14px}
    .pf-perms li i{color:var(--green);margin-top:3px}

    @keyframes pfUp{from{opacity:.001;transform:translateY(10px)}to{opacity:1;transform:none}}
    @keyframes pfSpin{to{transform:rotate(360deg)}}
</style>
@endsection

@section('scripts')
<script>
(function () {
    // Show / hide password
    document.querySelectorAll('.pf-eye').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.dataset.eye), show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            b.innerHTML = show ? '<i class="far fa-eye-slash"></i>' : '<i class="far fa-eye"></i>';
            b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            input.focus();
        });
    });

    // Strength meter
    var pw = document.getElementById('pf-new'), bar = document.getElementById('pf-meter-bar'), txt = document.getElementById('pf-meter-text');
    var conf = document.getElementById('pf-conf'), match = document.getElementById('pf-match');
    function strength(v) {
        var s = 0;
        if (v.length >= 8) s++;
        if (v.length >= 12) s++;
        if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
        if (/\d/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v)) s++;
        return Math.min(4, s);
    }
    function paint() {
        var v = pw.value, s = strength(v);
        var steps = [['0%', '#E0483F', 'Mix letters, numbers and a symbol for a strong password.'], ['25%', '#E0483F', 'Too weak'], ['50%', '#F7931E', 'Fair'], ['75%', '#16A36A', 'Good'], ['100%', '#16A36A', 'Strong']];
        var st = v ? steps[Math.max(1, s)] : steps[0];
        if (v && v.length < 8) st = ['15%', '#E0483F', 'At least 8 characters'];
        bar.style.width = st[0]; bar.style.background = st[1]; txt.textContent = st[2];
        txt.className = 'pf-hint' + (v ? (s >= 3 && v.length >= 8 ? ' is-good' : ' is-bad') : '');
        paintMatch();
    }
    function paintMatch() {
        if (!conf.value) { match.hidden = true; return; }
        match.hidden = false;
        var ok = conf.value === pw.value;
        match.textContent = ok ? 'Passwords match' : 'These two do not match yet';
        match.className = 'pf-hint ' + (ok ? 'is-good' : 'is-bad');
    }
    pw.addEventListener('input', paint);
    conf.addEventListener('input', paintMatch);

    // Unsaved changes hint on the details form
    var details = document.getElementById('details'), dirty = document.getElementById('pf-dirty');
    var start = new URLSearchParams(new FormData(details)).toString();
    details.addEventListener('input', function () {
        dirty.hidden = new URLSearchParams(new FormData(details)).toString() === start;
    });
    details.addEventListener('change', function () {
        dirty.hidden = new URLSearchParams(new FormData(details)).toString() === start;
    });

    // Busy state so a slow save is not clicked twice
    document.querySelectorAll('.pf-card form, form.pf-card').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (f.id === 'password' && conf.value !== pw.value) {
                e.preventDefault(); paintMatch(); conf.focus(); return;
            }
            f.querySelector('.pf-btn')?.classList.add('is-busy');
        });
    });
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('.pf-btn.is-busy').forEach(function (b) { b.classList.remove('is-busy'); });
    });

    // Opened from the menu's "Change password": bring that card into view
    if (location.hash === '#password' || {{ $p->any() ? 'true' : 'false' }}) {
        setTimeout(function () { document.getElementById('password').scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
    }
})();
</script>
@endsection
