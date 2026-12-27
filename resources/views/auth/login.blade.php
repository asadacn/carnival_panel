@php
    $t = fn ($en, $bn) => new \Illuminate\Support\HtmlString(
        '<span class="l-en">' . e($en) . '</span><span class="l-bn">' . e($bn) . '</span>'
    );
    $rememberedEmail = Cookie::get('email') ?? old('email');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Login | Carnival Easy Panel</title>
    <meta name="robots" content="noindex">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @include('pwa.head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        // Same language choice as the landing page, set before paint.
        (function () {
            var lang = 'bn';
            try { lang = localStorage.getItem('carnival-lang') || lang; } catch (e) {}
            if (lang !== 'en' && lang !== 'bn') lang = 'bn';
            document.documentElement.setAttribute('data-lang', lang);
            document.documentElement.lang = lang;
        })();
    </script>
    <style>
        /* Layout: split screen. Left = navy brand panel with the town illustration, right = a calm white sign-in form. */
        :root{
            --bg:#F6F7FB; --surface:#FFFFFF; --ink:#0F1B3D; --muted:#5A6482; --line:#E3E6F0;
            --brand:#E5267B; --brand-dark:#C21766; --navy:#13224F; --sky:#1E6FD9;
            --orange:#F7931E; --yellow:#FFC93C; --green:#22B573; --danger:#D93B3B; --danger-bg:#FDECEC;
            --f-display:"Outfit","Segoe UI",system-ui,sans-serif;
            --f-body:"Plus Jakarta Sans","Segoe UI",system-ui,sans-serif;
            --f-bn:"Hind Siliguri","Noto Sans Bengali",sans-serif;
            color-scheme:light;
        }
        *,*::before,*::after{box-sizing:border-box}
        html,body{height:100%}
        body{margin:0;background:var(--surface);color:var(--ink);font:400 15.5px/1.6 var(--f-body);-webkit-font-smoothing:antialiased}
        a{color:inherit}
        h1,h2{font-family:var(--f-display);letter-spacing:-.02em;line-height:1.12;margin:0;text-wrap:balance}
        p{margin:0}
        :focus-visible{outline:3px solid var(--sky);outline-offset:3px;border-radius:8px}
        @media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}

        .page{min-height:100%;display:grid;grid-template-columns:1.05fr 1fr}

        /* brand side */
        .brand{position:relative;overflow:hidden;background:var(--navy);color:#fff;padding:48px max(40px,env(safe-area-inset-left,0px));display:grid;grid-template-rows:auto 1fr auto;gap:32px}
        .brand .splash{position:absolute;border-radius:50%;filter:blur(70px);opacity:.35;pointer-events:none}
        .brand-top{display:flex;align-items:center;justify-content:space-between;gap:16px;position:relative}
        .brand-logo{background:#fff;border-radius:14px;padding:8px 14px;display:inline-flex}
        .brand-logo img{height:40px;width:auto;display:block}
        .back{font-size:14px;color:#B9C1DC;text-decoration:none;display:inline-flex;align-items:center;gap:8px;transition:color .2s}
        .back:hover{color:#fff}
        .brand-mid{display:grid;align-content:center;gap:28px;position:relative}
        .art{background:#fff;border-radius:24px;padding:14px;max-width:520px;width:100%;box-shadow:0 30px 60px -30px rgba(0,0,0,.6);animation:up .9s cubic-bezier(.2,.7,.2,1) both}
        .art svg{width:100%;height:auto;display:block;overflow:visible}
        .brand h2{font-size:clamp(26px,2.6vw,36px);font-weight:700;max-width:22ch}
        .brand h2 .paint{background:linear-gradient(90deg,#FF5FA2,var(--orange) 55%,var(--yellow));-webkit-background-clip:text;background-clip:text;color:transparent}
        .points{display:flex;flex-wrap:wrap;gap:10px 22px;font-size:14px;color:#C9D0E8}
        .points span{display:inline-flex;align-items:center;gap:8px}
        .points i{width:8px;height:8px;border-radius:50%;display:inline-block}
        .brand-foot{font-size:13px;color:#8F98BA;position:relative}

        /* illustration motion (shared partial) */
        .flow{stroke-dasharray:6 10;animation:flow 1.2s linear infinite}
        @keyframes flow{to{stroke-dashoffset:-32}}
        .wave{transform-origin:center;animation:wave 2.4s ease-out infinite;opacity:0}
        .wave.w2{animation-delay:.8s}.wave.w3{animation-delay:1.6s}
        @keyframes wave{0%{opacity:0;transform:scale(.6)}30%{opacity:1}100%{opacity:0;transform:scale(1.25)}}
        .win{animation:blink 4s ease-in-out infinite}
        .win.d2{animation-delay:1.3s}.win.d3{animation-delay:2.4s}
        @keyframes blink{50%{opacity:.55}}
        @keyframes up{from{transform:translateY(18px);opacity:.001}to{transform:none;opacity:1}}

        /* form side */
        .side{display:grid;grid-template-rows:auto 1fr auto;padding:28px max(24px,env(safe-area-inset-right,0px)) 28px 24px;background:var(--surface)}
        .side-top{display:flex;justify-content:flex-end;align-items:center;gap:12px}
        .m-logo{display:none;margin-right:auto}
        .m-logo img{height:38px;width:auto}
        .lang{display:inline-flex;padding:4px;border-radius:999px;background:var(--bg);border:1px solid var(--line)}
        .lang button{border:0;background:transparent;font:600 13px/1 var(--f-body);color:var(--muted);padding:8px 12px;border-radius:999px;cursor:pointer;transition:background .25s,color .25s}
        .lang button[data-set="bn"]{font-family:var(--f-bn);font-size:14px}
        .lang button[aria-pressed="true"]{background:var(--navy);color:#fff}

        .form-wrap{display:grid;align-content:center;justify-items:center;padding-block:32px}
        form.login{width:100%;max-width:400px;display:grid;gap:20px;animation:up .8s .1s cubic-bezier(.2,.7,.2,1) both}
        .hello{display:grid;gap:8px;margin-bottom:6px}
        .eyebrow{display:inline-flex;align-items:center;gap:10px;font:600 12.5px/1 var(--f-body);letter-spacing:.12em;text-transform:uppercase;color:var(--brand)}
        .eyebrow i{width:8px;height:8px;border-radius:50%;background:currentColor;box-shadow:12px 0 0 var(--orange),24px 0 0 var(--sky);margin-right:26px}
        .hello h1{font-size:clamp(30px,3vw,38px);font-weight:800;color:var(--navy)}
        .hello p{color:var(--muted)}

        .alert{display:flex;gap:12px;align-items:flex-start;background:var(--danger-bg);color:#8A1F1F;border:1px solid #F6C9C9;border-radius:12px;padding:12px 14px;font-size:14px}
        .alert svg{flex:0 0 auto;margin-top:2px;color:var(--danger)}
        .alert ul{margin:0;padding-left:0;list-style:none;display:grid;gap:2px}

        .field{display:grid;gap:8px}
        .field-head{display:flex;justify-content:space-between;align-items:baseline;gap:12px}
        .field label{font-weight:600;font-size:14px;color:var(--ink)}
        .field-head a{font-size:13.5px;font-weight:600;color:var(--sky);text-decoration:none}
        .field-head a:hover{text-decoration:underline}
        .input{position:relative}
        .input > svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#9AA2BD;pointer-events:none;transition:color .2s}
        .input input{width:100%;font:500 15.5px/1.3 var(--f-body);color:var(--ink);background:var(--bg);border:1.5px solid var(--line);border-radius:12px;padding:14px 46px 14px 44px;transition:border-color .2s,box-shadow .2s,background .2s}
        .input input::placeholder{color:#9AA2BD;font-weight:400}
        .input input:hover{border-color:#CDD2E3}
        .input input:focus{outline:none;border-color:var(--brand);background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.12)}
        .input:focus-within > svg{color:var(--brand)}
        .input input.bad{border-color:var(--danger);background:#fff}
        .err{color:var(--danger);font-size:13px}
        .eye{position:absolute;right:8px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#7A83A3;width:34px;height:34px;border-radius:8px;display:grid;place-items:center;cursor:pointer}
        .eye:hover{color:var(--ink);background:var(--line)}
        [hidden]{display:none!important}
        .caps{font-size:12.5px;color:var(--orange);font-weight:600}

        .check{display:flex;align-items:center;gap:10px;cursor:pointer;user-select:none;font-size:14.5px;color:var(--muted);width:max-content}
        .check input{position:absolute;opacity:0;pointer-events:none}
        .box{width:20px;height:20px;border-radius:6px;border:1.5px solid #C5CAE0;display:grid;place-items:center;background:#fff;transition:all .2s}
        .box svg{opacity:0;transform:scale(.6);transition:all .2s}
        .check input:checked + .box{background:var(--brand);border-color:var(--brand)}
        .check input:checked + .box svg{opacity:1;transform:none}
        .check input:focus-visible + .box{outline:3px solid var(--sky);outline-offset:2px}

        .submit{position:relative;display:inline-flex;align-items:center;justify-content:center;gap:10px;width:100%;padding:16px 24px;border:0;border-radius:12px;background:var(--brand);color:#fff;font:700 16px/1 var(--f-body);cursor:pointer;box-shadow:0 14px 28px -14px rgba(229,38,123,.8);transition:background .25s,transform .3s cubic-bezier(.2,.7,.2,1),box-shadow .3s}
        .submit:hover{background:var(--brand-dark);transform:translateY(-1px)}
        .submit svg.arrow{transition:transform .3s cubic-bezier(.2,.7,.2,1)}
        .submit:hover svg.arrow{transform:translateX(3px)}
        .submit .spin{display:none;width:18px;height:18px;border-radius:50%;border:2.5px solid rgba(255,255,255,.4);border-top-color:#fff;animation:spin .7s linear infinite}
        .submit.busy{pointer-events:none;opacity:.9}
        .submit.busy .spin{display:inline-block}
        .submit.busy svg.arrow{display:none}
        @keyframes spin{to{transform:rotate(360deg)}}

        .help{font-size:13.5px;color:var(--muted);text-align:center}
        .help b{color:var(--ink);font-variant-numeric:tabular-nums}
        .install{justify-self:center;display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:8px 14px;border:0;border-radius:10px;background:transparent;color:var(--sky);font-family:inherit;font-weight:600;font-size:14px;cursor:pointer}
        .install:hover{background:var(--bg)}
        .side-foot{font-size:12.5px;color:#9AA2BD;text-align:center}

        /* language */
        html[data-lang="bn"] .l-en, html[data-lang="en"] .l-bn{display:none}
        html[data-lang="bn"] body{font-family:var(--f-bn);font-size:16px}
        html[data-lang="bn"] h1, html[data-lang="bn"] h2{font-family:var(--f-bn);font-weight:700;letter-spacing:0;line-height:1.3}
        html[data-lang="bn"] .eyebrow{letter-spacing:.04em;font-family:var(--f-bn);font-size:14px}
        html[data-lang="bn"] .submit, html[data-lang="bn"] .input input{font-family:var(--f-bn)}
        .swap{transition:opacity .22s ease}
        body.switching .swap{opacity:0}

        @media (max-width:960px){
            .page{grid-template-columns:1fr}
            .brand{display:none}
            .m-logo{display:inline-flex}
            .side{min-height:100%;background:linear-gradient(180deg,#FCE9F2 0,var(--surface) 260px)}
        }
    </style>
</head>
<body>
<div class="page">
    <aside class="brand">
        <span class="splash" style="width:360px;height:360px;background:var(--brand);left:-140px;top:-120px"></span>
        <span class="splash" style="width:320px;height:320px;background:var(--orange);right:-120px;bottom:-100px"></span>

        <div class="brand-top">
            <a class="brand-logo" href="{{ url('/') }}" aria-label="Carnival home"><img src="{{ asset('img/logo.png') }}" alt="Carnival"></a>
            <a class="back swap" href="{{ url('/') }}">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M13 8H3M7 4L3 8l4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                {{ $t('Back to website', 'ওয়েবসাইটে ফিরে যান') }}
            </a>
        </div>

        <div class="brand-mid swap">
            <div class="art">@include('partials.carnival-town-art')</div>
            <h2>
                <span class="l-en">Every connection in <span class="paint">Bakshiganj</span>, managed from one panel</span>
                <span class="l-bn"><span class="paint">বকশীগঞ্জের</span> প্রতিটি সংযোগ, এক প্যানেল থেকে</span>
            </h2>
            <div class="points">
                <span><i style="background:var(--brand)"></i>{{ $t('Clients & billing', 'ক্লায়েন্ট ও বিল') }}</span>
                <span><i style="background:var(--orange)"></i>{{ $t('Hotspot & MikroTik', 'হটস্পট ও মাইক্রোটিক') }}</span>
                <span><i style="background:var(--sky)"></i>{{ $t('Tickets & SMS', 'টিকিট ও এসএমএস') }}</span>
            </div>
        </div>

        <div class="brand-foot swap">{{ $t('Carnival Internet · Paschim Bazar, Bakshiganj, Jamalpur', 'কার্নিভাল ইন্টারনেট · পশ্চিম বাজার, বকশীগঞ্জ, জামালপুর') }}</div>
    </aside>

    <main class="side">
        <div class="side-top">
            <a class="m-logo" href="{{ url('/') }}" aria-label="Carnival home"><img src="{{ asset('img/logo.png') }}" alt="Carnival"></a>
            <div class="lang" role="group" aria-label="Language">
                <button type="button" data-set="en" aria-pressed="false">EN</button>
                <button type="button" data-set="bn" aria-pressed="false">বাং</button>
            </div>
        </div>

        <div class="form-wrap swap">
            <form class="login" method="POST" action="{{ route('login') }}" id="login-form" novalidate>
                @csrf
                <div class="hello">
                    <span class="eyebrow"><i></i>{{ $t('Carnival Easy Panel', 'কার্নিভাল ইজি প্যানেল') }}</span>
                    <h1>{{ $t('Welcome back', 'আবার স্বাগতম') }}</h1>
                    <p>{{ $t('Sign in with your staff account to continue.', 'চালিয়ে যেতে আপনার স্টাফ অ্যাকাউন্ট দিয়ে লগইন করুন।') }}</p>
                </div>

                @if ($errors->any())
                    <div class="alert" role="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 16.5v.5"/></svg>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="field">
                    <label for="email">{{ $t('Email', 'ইমেইল') }}</label>
                    <div class="input">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                        <input id="email" type="email" name="email" autocomplete="username"
                               class="{{ $errors->has('email') ? 'bad' : '' }}"
                               placeholder="you@carnival.net" value="{{ $rememberedEmail }}"
                               {{ $rememberedEmail ? '' : 'autofocus' }} required
                               @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-err" @endif>
                    </div>
                    @if ($errors->has('email'))<span class="err" id="email-err">{{ $errors->first('email') }}</span>@endif
                </div>

                <div class="field">
                    <div class="field-head">
                        <label for="password">{{ $t('Password', 'পাসওয়ার্ড') }}</label>
                        @if (Route::has('password.request'))
                            <a href="{{ route('password.request') }}">{{ $t('Forgot password?', 'পাসওয়ার্ড ভুলে গেছেন?') }}</a>
                        @endif
                    </div>
                    <div class="input">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                        <input id="password" type="password" name="password" autocomplete="current-password"
                               class="{{ $errors->has('password') ? 'bad' : '' }}"
                               placeholder="••••••••" {{ $rememberedEmail ? 'autofocus' : '' }} required
                               @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-err" @endif>
                        <button type="button" class="eye" id="toggle-pass" aria-label="Show password" aria-pressed="false">
                            <svg class="eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-shut" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden><path d="M17.9 17.9A10.8 10.8 0 0 1 12 19C5 19 1 12 1 12a19.8 19.8 0 0 1 5.1-5.9M9.9 5.2A10 10 0 0 1 12 5c7 0 11 7 11 7a19.9 19.9 0 0 1-2.2 3.2M1 1l22 22"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/></svg>
                        </button>
                    </div>
                    @if ($errors->has('password'))<span class="err" id="password-err">{{ $errors->first('password') }}</span>@endif
                    <span class="caps" id="caps" hidden>{{ $t('Caps Lock is on', 'ক্যাপস লক চালু আছে') }}</span>
                </div>

                <label class="check" for="remember">
                    <input type="checkbox" name="remember" id="remember" {{ (Cookie::get('remember') !== null || old('remember')) ? 'checked' : '' }}>
                    <span class="box"><svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M2 6.5l2.5 2.5L10 3.5" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    {{ $t('Keep me signed in', 'লগইন মনে রাখুন') }}
                </label>

                <button type="submit" class="submit" id="submit">
                    <span class="spin" aria-hidden="true"></span>
                    {{ $t('Sign in', 'লগইন করুন') }}
                    <svg class="arrow" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>

                <p class="help">
                    <span class="l-en">No account or locked out? Ask the office admin.</span>
                    <span class="l-bn">অ্যাকাউন্ট নেই বা লগইন হচ্ছে না? অফিসের অ্যাডমিনকে জানান।</span>
                </p>

                {{-- hidden until the browser can install (public/pwa/pwa.js) --}}
                <button type="button" class="install" data-pwa-install hidden>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                    {{ $t('Install app', 'অ্যাপ ইনস্টল করুন') }}
                </button>
            </form>
        </div>

        <div class="side-foot swap">© {{ date('Y') }} Carnival Internet</div>
    </main>
</div>

<script>
(function () {
    var root = document.documentElement, buttons = document.querySelectorAll('.lang button');
    function mark(lang) {
        buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.set === lang ? 'true' : 'false'); });
    }
    function setLang(lang) {
        if (root.getAttribute('data-lang') === lang) return;
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        document.body.classList.add('switching');
        setTimeout(function () {
            root.setAttribute('data-lang', lang);
            root.lang = lang;
            mark(lang);
            try { localStorage.setItem('carnival-lang', lang); } catch (e) {}
            document.body.classList.remove('switching');
        }, reduce ? 0 : 220);
    }
    mark(root.getAttribute('data-lang') || 'bn');
    buttons.forEach(function (b) { b.addEventListener('click', function () { setLang(b.dataset.set); }); });

    // Show / hide password
    var pass = document.getElementById('password'), eye = document.getElementById('toggle-pass');
    eye.addEventListener('click', function () {
        var show = pass.type === 'password';
        pass.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', show ? 'true' : 'false');
        eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        eye.querySelector('.eye-open').hidden = show;
        eye.querySelector('.eye-shut').hidden = !show;
        pass.focus();
    });

    // Caps Lock hint
    var caps = document.getElementById('caps');
    pass.addEventListener('keyup', function (e) {
        if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock');
    });

    // Light check before sending, then a busy state so nobody double-clicks
    var form = document.getElementById('login-form'), submit = document.getElementById('submit'),
        email = document.getElementById('email');
    form.addEventListener('submit', function (e) {
        var bad = false;
        [email, pass].forEach(function (el) {
            var ok = el.value.trim() !== '' && (el !== email || /^\S+@\S+\.\S+$/.test(el.value.trim()));
            el.classList.toggle('bad', !ok);
            if (!ok && !bad) { el.focus(); bad = true; }
        });
        if (bad) { e.preventDefault(); return; }
        submit.classList.add('busy');
    });
    [email, pass].forEach(function (el) {
        el.addEventListener('input', function () { el.classList.remove('bad'); });
    });
    // If the browser restores this page from history, drop the busy state.
    window.addEventListener('pageshow', function () { submit.classList.remove('busy'); });
})();
</script>
</body>
</html>
