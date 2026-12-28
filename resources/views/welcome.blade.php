<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Carnival Internet · Bakshiganj</title>
    <meta name="description" content="Carnival Internet: fast, stable broadband and Wi-Fi hotspot for Paschim Bazar, Bakshiganj, Jamalpur. Local support, simple monthly packages.">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        // Pick the language before the page paints so there is no flash of the other one.
        (function () {
            var lang = 'bn';
            try { lang = localStorage.getItem('carnival-lang') || lang; } catch (e) {}
            if (lang !== 'en' && lang !== 'bn') lang = 'bn';
            document.documentElement.setAttribute('data-lang', lang);
            document.documentElement.lang = lang;
        })();
    </script>
    <style>
        /* Layout: clean corporate navy-on-white page; the paint-splash colours of the Carnival logo live only in the illustrations and small accents */
        :root{
            --bg:#F6F7FB; --surface:#FFFFFF; --ink:#0F1B3D; --muted:#5A6482; --line:#E3E6F0;
            --brand:#E5267B; --brand-dark:#C21766; --navy:#13224F; --sky:#1E6FD9;
            --orange:#F7931E; --yellow:#FFC93C; --green:#22B573; --coral:#F25C54;
            --soft:#FCE9F2;
            --shadow:0 1px 2px rgba(15,27,61,.05),0 18px 40px -18px rgba(15,27,61,.22);
            --f-display:"Outfit","Segoe UI",system-ui,sans-serif;
            --f-body:"Plus Jakarta Sans","Segoe UI",system-ui,sans-serif;
            --f-bn:"Hind Siliguri","Noto Sans Bengali",sans-serif;
            --max:1180px; --r:16px;
            color-scheme:light;
        }
        *,*::before,*::after{box-sizing:border-box}
        html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
        body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.65 var(--f-body);-webkit-font-smoothing:antialiased;overflow-x:hidden}
        img{max-width:100%;display:block}
        a{color:inherit}
        h1,h2,h3{font-family:var(--f-display);letter-spacing:-.02em;line-height:1.08;margin:0;text-wrap:balance}
        p{margin:0}
        .bn{font-family:var(--f-bn)}
        .wrap{max-width:var(--max);margin-inline:auto;padding-left:max(20px,env(safe-area-inset-left,0px));padding-right:max(20px,env(safe-area-inset-right,0px))}
        :focus-visible{outline:3px solid var(--sky);outline-offset:3px;border-radius:8px}
        @media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{animation:none!important;transition:none!important}}

        .eyebrow{display:inline-flex;align-items:center;gap:10px;font:600 13px/1 var(--f-body);letter-spacing:.12em;text-transform:uppercase;color:var(--brand)}
        .eyebrow i{width:8px;height:8px;border-radius:50%;background:currentColor;box-shadow:12px 0 0 var(--orange),24px 0 0 var(--sky);margin-right:26px}

        .btn{display:inline-flex;align-items:center;justify-content:center;gap:10px;padding:14px 24px;border-radius:999px;font:600 15px/1 var(--f-body);text-decoration:none;border:1.5px solid transparent;cursor:pointer;transition:transform .3s cubic-bezier(.2,.7,.2,1),background .25s,border-color .25s,box-shadow .3s;white-space:nowrap}
        .btn svg{transition:transform .3s cubic-bezier(.2,.7,.2,1)}
        .btn:hover svg{transform:translateX(3px)}
        .btn-brand{background:var(--brand);color:#fff;box-shadow:0 12px 26px -12px rgba(229,38,123,.7)}
        .btn-brand:hover{background:var(--brand-dark);transform:translateY(-2px)}
        .btn-line{border-color:var(--line);background:var(--surface);color:var(--ink)}
        .btn-line:hover{border-color:var(--ink)}
        .btn-navy{background:var(--navy);color:#fff}
        .btn-navy:hover{background:#0a1638;transform:translateY(-2px)}

        /* nav */
        body::before{content:"";position:fixed;inset:0 0 auto;height:env(safe-area-inset-top,0px);z-index:60;background:var(--surface)}
        .nav{position:sticky;top:env(safe-area-inset-top,0px);z-index:50;background:rgba(255,255,255,.86);backdrop-filter:saturate(1.5) blur(14px);-webkit-backdrop-filter:saturate(1.5) blur(14px);border-bottom:1px solid transparent;transition:border-color .3s,box-shadow .3s}
        .nav.scrolled{border-bottom-color:var(--line);box-shadow:0 8px 24px -20px rgba(15,27,61,.4)}
        .nav-in{display:flex;align-items:center;justify-content:space-between;gap:20px;height:76px}
        .nav-logo img{height:46px;width:auto}
        .nav-links{display:flex;gap:30px;font-weight:500;font-size:15px}
        .nav-links a{text-decoration:none;color:var(--muted);transition:color .2s;position:relative}
        .nav-links a::after{content:"";position:absolute;left:0;right:100%;bottom:-6px;height:2px;background:var(--brand);transition:right .3s}
        .nav-links a:hover{color:var(--ink)}
        .nav-links a:hover::after{right:0}
        .nav-cta{display:flex;gap:10px;align-items:center}
        .nav .btn{padding:11px 18px;font-size:14px}
        @media (max-width:900px){.nav-links{display:none}}
        @media (max-width:520px){.nav .btn-line{display:none}.nav-logo img{height:38px}}

        /* hero */
        .hero{position:relative;overflow:hidden;background:linear-gradient(180deg,var(--surface) 0%,var(--bg) 100%);padding-block:64px 88px}
        .hero-grid{display:grid;grid-template-columns:1fr 1.08fr;gap:56px;align-items:center}
        .hero-copy{display:grid;gap:26px;min-width:0;animation:up .9s cubic-bezier(.2,.7,.2,1) both}
        .hero h1{font-size:clamp(40px,5.6vw,72px);font-weight:800;color:var(--navy)}
        .hero h1 .paint{background:linear-gradient(90deg,var(--brand),var(--orange) 55%,var(--yellow));-webkit-background-clip:text;background-clip:text;color:transparent}
        .hero .bn-line{font:600 clamp(18px,2vw,22px)/1.4 var(--f-bn);color:var(--brand)}
        .lede{font-size:18px;color:var(--muted);max-width:50ch}
        .hero-cta{display:flex;flex-wrap:wrap;gap:12px}
        .trust{display:flex;flex-wrap:wrap;gap:22px;font-size:14px;color:var(--muted)}
        .trust span{display:inline-flex;align-items:center;gap:8px}
        .trust svg{color:var(--green);flex:0 0 auto}
        .hero-art{position:relative;min-width:0;animation:up 1s .15s cubic-bezier(.2,.7,.2,1) both}
        .hero-art svg{width:100%;height:auto;display:block;overflow:visible}
        .float-card{position:absolute;background:var(--surface);border:1px solid var(--line);border-radius:14px;box-shadow:var(--shadow);padding:12px 14px;display:flex;align-items:center;gap:12px;font-size:13px;line-height:1.3}
        .float-card b{display:block;font:700 18px/1.1 var(--f-display);color:var(--navy)}
        .float-card .ic{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;color:#fff;flex:0 0 auto}
        .fc-1{left:-6px;bottom:18%;animation:bob 6s ease-in-out infinite}
        .fc-2{right:0;top:4%;animation:bob 7s 1s ease-in-out infinite}
        @keyframes bob{50%{transform:translateY(-10px)}}
        @keyframes up{from{transform:translateY(20px);opacity:.001}to{transform:none;opacity:1}}
        .flow{stroke-dasharray:6 10;animation:flow 1.2s linear infinite}
        @keyframes flow{to{stroke-dashoffset:-32}}
        .wave{transform-origin:center;animation:wave 2.4s ease-out infinite;opacity:0}
        .wave.w2{animation-delay:.8s}.wave.w3{animation-delay:1.6s}
        @keyframes wave{0%{opacity:0;transform:scale(.6)}30%{opacity:1}100%{opacity:0;transform:scale(1.25)}}
        .win{animation:blink 4s ease-in-out infinite}
        .win.d2{animation-delay:1.3s}.win.d3{animation-delay:2.4s}
        @keyframes blink{50%{opacity:.55}}
        @media (max-width:960px){.hero-grid{grid-template-columns:1fr}.fc-1{left:6px;bottom:4%}.fc-2{right:6px}}

        /* sections */
        section.block{padding-block:104px}
        .head{display:grid;gap:16px;max-width:680px;margin-bottom:52px}
        .head.center{margin-inline:auto;text-align:center;justify-items:center}
        .head h2{font-size:clamp(30px,3.8vw,46px);font-weight:700;color:var(--navy)}
        .head p{color:var(--muted);font-size:17px}
        @media (max-width:760px){section.block{padding-block:76px}}

        /* features */
        .features{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}
        .feat{background:var(--surface);border:1px solid var(--line);border-radius:var(--r);padding:30px 28px;display:grid;gap:14px;align-content:start;transition:transform .35s cubic-bezier(.2,.7,.2,1),box-shadow .35s,border-color .35s}
        .feat:hover{transform:translateY(-4px);box-shadow:var(--shadow);border-color:transparent}
        .feat .ic{width:52px;height:52px;border-radius:14px;display:grid;place-items:center;color:#fff}
        .feat h3{font-size:20px;font-weight:700;color:var(--navy)}
        .feat p{color:var(--muted);font-size:15px}
        @media (max-width:960px){.features{grid-template-columns:1fr 1fr}}
        @media (max-width:600px){.features{grid-template-columns:1fr}}

        /* packages */
        .pk-band{background:var(--navy);color:#fff;position:relative;overflow:hidden}
        .pk-band .head h2{color:#fff}
        .pk-band .head p{color:#B9C1DC}
        .pk-band .eyebrow{color:var(--yellow)}
        .splash{position:absolute;border-radius:50%;filter:blur(60px);opacity:.35;pointer-events:none}
        .packages{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:20px;position:relative}
        .pk{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.14);border-radius:20px;padding:30px 26px;display:grid;grid-template-rows:auto auto 1fr auto;gap:16px;transition:transform .35s cubic-bezier(.2,.7,.2,1),background .35s,border-color .35s}
        .pk:hover{transform:translateY(-6px);background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.3)}
        .pk.hot{background:var(--surface);color:var(--ink);border-color:var(--surface);position:relative}
        .pk .tag{position:absolute;top:-12px;right:22px;background:var(--brand);color:#fff;font:600 11px/1 var(--f-body);letter-spacing:.1em;text-transform:uppercase;padding:7px 11px;border-radius:999px}
        .pk h3{font-size:22px;font-weight:700}
        .pk .price{font:800 44px/1 var(--f-display);letter-spacing:-.03em;font-variant-numeric:tabular-nums}
        .pk .price small{font:500 14px/1 var(--f-body);letter-spacing:0;opacity:.7;margin-left:4px}
        .pk .desc{font-size:14.5px;opacity:.8;white-space:pre-line}
        .pk .btn{width:100%}
        .pk:not(.hot) .btn{background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2)}
        .pk:not(.hot) .btn:hover{background:#fff;color:var(--navy)}
        .pk-note{margin-top:28px;color:#B9C1DC;font-size:14px;text-align:center;position:relative}
        .pk-empty{background:rgba(255,255,255,.06);border:1px dashed rgba(255,255,255,.25);border-radius:20px;padding:40px;text-align:center;display:grid;gap:16px;justify-items:center}

        /* steps */
        .steps{display:grid;grid-template-columns:repeat(3,1fr);gap:28px;position:relative}
        .steps::before{content:"";position:absolute;top:32px;left:16%;right:16%;border-top:2px dashed var(--line)}
        .step{display:grid;gap:12px;justify-items:center;text-align:center;position:relative}
        .step .n{width:64px;height:64px;border-radius:50%;background:var(--surface);border:2px solid var(--line);display:grid;place-items:center;font:800 22px/1 var(--f-display);color:var(--navy);transition:all .35s}
        .step:hover .n{background:var(--brand);border-color:var(--brand);color:#fff;transform:scale(1.06)}
        .step h3{font-size:20px;color:var(--navy);margin-top:6px}
        .step p{color:var(--muted);font-size:15px;max-width:30ch}
        @media (max-width:760px){.steps{grid-template-columns:1fr}.steps::before{display:none}}

        /* hotspot + coverage */
        .split{display:grid;grid-template-columns:1fr 1fr;gap:24px}
        .panel{border-radius:22px;padding:40px;display:grid;gap:18px;align-content:start;min-width:0}
        .panel h3{font-size:clamp(24px,2.6vw,32px);font-weight:700}
        .panel p{font-size:16px}
        .p-hot{background:linear-gradient(135deg,var(--brand),#F0566A 60%,var(--orange));color:#fff;position:relative;overflow:hidden}
        .p-hot p{opacity:.92}
        .p-hot .rings{position:absolute;right:-60px;bottom:-60px;width:260px;height:260px;opacity:.25}
        .p-cov{background:var(--surface);border:1px solid var(--line)}
        .p-cov p{color:var(--muted)}
        .chips{display:flex;flex-wrap:wrap;gap:8px}
        .chips span{font-size:13.5px;font-weight:500;padding:8px 13px;border-radius:999px;background:var(--bg);border:1px solid var(--line);color:var(--ink)}
        .chips span::before{content:"";display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--green);margin-right:8px;vertical-align:2px}
        @media (max-width:860px){.split{grid-template-columns:1fr}.panel{padding:30px}}

        /* support: how a complaint is handled */
        .sp-grid{display:grid;grid-template-columns:1.05fr .95fr;gap:48px;align-items:center}
        .sp-flow{display:grid;gap:14px;counter-reset:sp}
        .sp-item{display:grid;grid-template-columns:auto 1fr;gap:16px;align-items:start;padding:18px 20px;border-radius:18px;background:var(--surface);border:1px solid var(--line);transition:transform .35s cubic-bezier(.2,.7,.2,1),box-shadow .35s,border-color .35s}
        .sp-item:hover{transform:translateX(4px);box-shadow:var(--shadow);border-color:transparent}
        .sp-item .ic{width:46px;height:46px;border-radius:14px;display:grid;place-items:center;color:#fff}
        .sp-item h3{font-size:18px;color:var(--navy);margin-bottom:4px}
        .sp-item p{color:var(--muted);font-size:15px}
        .sp-phone{justify-self:center;width:min(100%,360px);background:var(--navy);border-radius:38px;padding:14px;box-shadow:0 40px 80px -40px rgba(19,34,79,.7);position:relative}
        .sp-screen{background:#EEF1F8;border-radius:28px;padding:22px 16px 26px;display:grid;gap:12px;min-height:440px;align-content:start}
        .sp-top{display:flex;align-items:center;gap:10px;padding-bottom:10px;border-bottom:1px solid #DCE1EE}
        .sp-top i{width:34px;height:34px;border-radius:50%;background:var(--brand);display:grid;place-items:center;color:#fff;font:800 14px/1 var(--f-display);font-style:normal}
        .sp-top b{font:700 15px/1.2 var(--f-display);color:var(--navy)}
        .sp-top small{display:block;font-size:11.5px;color:var(--muted)}
        .sp-msg{background:#fff;border-radius:16px 16px 16px 4px;padding:11px 13px;font-family:var(--f-bn);font-size:14.5px;line-height:1.55;color:var(--ink);box-shadow:0 8px 18px -14px rgba(19,34,79,.6);white-space:pre-line;opacity:0;transform:translateY(10px);animation:spIn .6s cubic-bezier(.2,.7,.2,1) forwards}
        .sp-msg:nth-of-type(2){animation-delay:.5s}.sp-msg:nth-of-type(3){animation-delay:1s}
        .sp-msg time{display:block;text-align:right;font:500 11px/1 var(--f-body);color:var(--muted);margin-top:6px}
        @keyframes spIn{to{opacity:1;transform:none}}
        .sp-alert{margin-top:40px;display:flex;gap:18px;align-items:center;padding:22px 26px;border-radius:20px;background:linear-gradient(90deg,#FFF1F0,#FFF7ED);border:1px solid #FDD5CF}
        .sp-alert .ic{width:52px;height:52px;border-radius:16px;display:grid;place-items:center;background:var(--coral);color:#fff;flex:0 0 auto}
        .sp-alert h3{font-size:19px;color:#9F1C1C;margin-bottom:4px}
        .sp-alert p{color:#7A2E0E;font-size:15px}
        @media (max-width:900px){.sp-grid{grid-template-columns:1fr;gap:36px}.sp-alert{flex-direction:column;align-items:flex-start}}
        @media (prefers-reduced-motion:reduce){.sp-msg{animation:none;opacity:1;transform:none}}

        /* contact */
        .cta{background:var(--surface);border:1px solid var(--line);border-radius:26px;padding:clamp(32px,5vw,60px);display:grid;grid-template-columns:1.2fr 1fr;gap:40px;align-items:center;box-shadow:var(--shadow);position:relative;overflow:hidden}
        .cta h2{font-size:clamp(30px,3.8vw,46px);color:var(--navy)}
        .cta p{color:var(--muted);font-size:17px;margin-top:14px}
        .contact-list{display:grid;gap:14px}
        .citem{display:flex;gap:14px;align-items:center;padding:16px 18px;border-radius:14px;background:var(--bg);border:1px solid var(--line)}
        .citem .ic{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;color:#fff;flex:0 0 auto}
        .citem small{display:block;color:var(--muted);font-size:12.5px;text-transform:uppercase;letter-spacing:.08em}
        .citem b{font:700 18px/1.3 var(--f-display);color:var(--navy);font-variant-numeric:tabular-nums}
        .citem a{text-decoration:none}
        @media (max-width:860px){.cta{grid-template-columns:1fr}}

        footer{padding-block:40px;color:var(--muted);font-size:14px}
        .foot{display:flex;flex-wrap:wrap;justify-content:space-between;gap:16px;align-items:center;border-top:1px solid var(--line);padding-top:28px}
        .foot img{height:34px;width:auto}
        .foot a{text-decoration:none}
        .foot a:hover{color:var(--ink)}

        .reveal{transition:transform .9s cubic-bezier(.2,.7,.2,1)}
        .reveal.pre{transform:translateY(26px)}

        /* language: every text has an English and a Bangla twin, the root attribute picks one */
        html[data-lang="bn"] .l-en, html[data-lang="en"] .l-bn{display:none}
        html[data-lang="bn"] body{font-family:var(--f-bn);font-size:16.5px}
        html[data-lang="bn"] h1, html[data-lang="bn"] h2, html[data-lang="bn"] h3{font-family:var(--f-bn);font-weight:700;letter-spacing:0;line-height:1.25}
        html[data-lang="bn"] .hero h1{font-size:clamp(36px,5vw,62px)}
        html[data-lang="bn"] .eyebrow{letter-spacing:.04em;font-family:var(--f-bn);font-size:14px}
        html[data-lang="bn"] .btn{font-family:var(--f-bn);font-size:15.5px}
        main, footer{transition:opacity .25s ease}
        body.switching main, body.switching footer{opacity:0}
        .lang{display:inline-flex;padding:4px;border-radius:999px;background:var(--bg);border:1px solid var(--line)}
        .lang button{border:0;background:transparent;font:600 13px/1 var(--f-body);color:var(--muted);padding:8px 12px;border-radius:999px;cursor:pointer;transition:background .25s,color .25s}
        .lang button[data-set="bn"]{font-family:var(--f-bn);font-size:14px}
        .lang button[aria-pressed="true"]{background:var(--navy);color:#fff}
        @media (max-width:520px){.lang button{padding:8px 10px}}
    </style>
</head>
<body>
@php
    $phone = '01770033448';
    $hotIndex = $packages->count() >= 3 ? intdiv($packages->count(), 2) : -1;

    // Bangla digits for numbers shown in the Bangla version.
    $bnNum = fn ($v) => strtr((string) $v, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);

    // One text, two languages. CSS shows the one that matches <html data-lang>.
    $t = fn ($en, $bn) => new \Illuminate\Support\HtmlString(
        '<span class="l-en">' . e($en) . '</span><span class="l-bn">' . e($bn) . '</span>'
    );
    $phoneBn = $bnNum($phone);
    $check = '<svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="9" fill="currentColor" opacity=".15"/><path d="M6 10.5l2.5 2.5L14 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp

<header class="nav" id="nav">
    <div class="wrap nav-in">
        <a class="nav-logo" href="#top" aria-label="Carnival home"><img src="{{ asset('img/logo.png') }}" alt="Carnival - Live with passion"></a>
        <nav class="nav-links" aria-label="Main">
            <a href="#why">{{ $t('Why Carnival', 'কেন কার্নিভাল') }}</a>
            <a href="#support">{{ $t('Support', 'সাপোর্ট') }}</a>
            <a href="#packages">{{ $t('Packages', 'প্যাকেজ') }}</a>
            <a href="#connect">{{ $t('Get connected', 'সংযোগ নিন') }}</a>
            <a href="#contact">{{ $t('Contact', 'যোগাযোগ') }}</a>
            <a href="{{ route('portal.login') }}">{{ $t('My bill', 'আমার বিল') }}</a>
        </nav>
        <div class="nav-cta">
            <div class="lang" role="group" aria-label="Language">
                <button type="button" data-set="en" aria-pressed="false">EN</button>
                <button type="button" data-set="bn" aria-pressed="false">বাং</button>
            </div>
            @if (Route::has('login'))
                @auth
                    <a class="btn btn-navy" href="{{ route('dashboard') }}">@can('dashboard.view'){{ $t('Dashboard', 'ড্যাশবোর্ড') }}@else{{ $t('Open panel', 'প্যানেল খুলুন') }}@endcan</a>
                @else
                    <a class="btn btn-navy" href="{{ route('login') }}">{{ $t('Login', 'লগইন') }}</a>
                @endauth
            @endif
        </div>
    </div>
</header>

<main id="top">
    {{-- HERO --}}
    <section class="hero">
        <div class="wrap hero-grid">
            <div class="hero-copy">
                <span class="eyebrow"><i></i>{{ $t('Broadband · Wi-Fi hotspot', 'ব্রডব্যান্ড · ওয়াই-ফাই হটস্পট') }}</span>
                <h1>
                    <span class="l-en">Fast, stable internet for <span class="paint">Bakshiganj</span></span>
                    <span class="l-bn"><span class="paint">বকশীগঞ্জে</span> দ্রুত ও নির্ভরযোগ্য ইন্টারনেট</span>
                </h1>
                <p class="bn-line l-en bn">বকশীগঞ্জে ঘরে ঘরে দ্রুত ও নির্ভরযোগ্য ইন্টারনেট</p>
                <p class="lede">{{ $t(
                    'Carnival Internet connects homes, shops and offices across Paschim Bazar and nearby areas with reliable broadband, simple monthly packages and a support team that lives right here.',
                    'কার্নিভাল ইন্টারনেট পশ্চিম বাজার ও আশেপাশের এলাকার বাসা, দোকান আর অফিসে দিচ্ছে নির্ভরযোগ্য ব্রডব্যান্ড, সহজ মাসিক প্যাকেজ আর এলাকারই একটি সাপোর্ট টিম।'
                ) }}</p>
                <div class="hero-cta">
                    <a class="btn btn-brand" href="#packages">{{ $t('See packages', 'প্যাকেজ দেখুন') }}
                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                    <a class="btn btn-line" href="tel:{{ $phone }}">{{ $t('Request a connection', 'সংযোগের জন্য কল করুন') }}</a>
                    <a class="btn btn-line" href="{{ route('portal.login') }}">{{ $t('See my bill', 'আমার বিল দেখুন') }}</a>
                </div>
                <div class="trust">
                    <span>{!! $check !!}{{ $t('Local support team', 'স্থানীয় সাপোর্ট টিম') }}</span>
                    <span>{!! $check !!}{{ $t('Fixed monthly bill', 'নির্দিষ্ট মাসিক বিল') }}</span>
                    <span>{!! $check !!}{{ $t('SMS bill reminders', 'এসএমএসে বিলের রিমাইন্ডার') }}</span>
                    <span>{!! $check !!}{{ $t('SMS update on every complaint', 'প্রতিটি অভিযোগের আপডেট এসএমএসে') }}</span>
                </div>
            </div>

            <div class="hero-art">
                @include('partials.carnival-town-art')

                <div class="float-card fc-1" aria-hidden="true">
                    <span class="ic" style="background:var(--green)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round"><path d="M2 9a15 15 0 0 1 20 0M5 13a10 10 0 0 1 14 0M8.5 16.5a5 5 0 0 1 7 0"/><circle cx="12" cy="20" r="1" fill="#fff"/></svg></span>
                    <span><b>{{ $t('Online', 'অনলাইন') }}</b>{{ $t('Connection active', 'সংযোগ সচল আছে') }}</span>
                </div>
                <div class="float-card fc-2" aria-hidden="true">
                    <span class="ic" style="background:var(--brand)"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg></span>
                    <span><b>{{ $t('Local help', 'স্থানীয় সেবা') }}</b>{{ $t('Paschim Bazar office', 'পশ্চিম বাজার অফিস') }}</span>
                </div>
            </div>
        </div>
    </section>

    {{-- WHY --}}
    <section class="block" id="why">
        <div class="wrap">
            <div class="head center reveal">
                <span class="eyebrow"><i></i>{{ $t('Why Carnival', 'কেন কার্নিভাল') }}</span>
                <h2>{{ $t('Internet you can depend on, from people you know', 'চেনা মানুষের কাছ থেকে ভরসার ইন্টারনেট') }}</h2>
                <p>{{ $t(
                    'We are a local provider. When something goes wrong, you talk to our own team in Bakshiganj, not a call centre far away.',
                    'আমরা এলাকার প্রতিষ্ঠান। কোনো সমস্যা হলে আপনি কথা বলবেন বকশীগঞ্জে আমাদের নিজস্ব টিমের সাথে, দূরের কোনো কল সেন্টারের সাথে নয়।'
                ) }}</p>
            </div>
            <div class="features reveal">
                <article class="feat">
                    <span class="ic" style="background:var(--brand)"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></span>
                    <h3>{{ $t('Stable speed', 'স্থির স্পিড') }}</h3>
                    <p>{{ $t('Fibre backbone with managed bandwidth, so your speed holds up in the evening when everyone is online.', 'ফাইবার ব্যাকবোন আর নিয়ন্ত্রিত ব্যান্ডউইথ, তাই সন্ধ্যায় সবাই অনলাইনে থাকলেও স্পিড কমে না।') }}</p>
                </article>
                <article class="feat">
                    <span class="ic" style="background:var(--sky)"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1v-6h3zM3 19a2 2 0 0 0 2 2h1v-6H3z"/></svg></span>
                    <h3>{{ $t('Support you can follow', 'যে সাপোর্ট আপনি দেখতে পান') }}</h3>
                    <p>{{ $t('Every complaint gets a ticket number. You get an SMS when we receive it, who is coming and by when, and what was fixed.', 'প্রতিটি অভিযোগের একটি টিকেট নম্বর থাকে। অভিযোগ গ্রহণ, কে আসছেন ও কখনের মধ্যে, আর কী ঠিক করা হলো, সব এসএমএসে জানতে পারবেন।') }}</p>
                </article>
                <article class="feat">
                    <span class="ic" style="background:var(--orange)"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/></svg></span>
                    <h3>{{ $t('Simple billing', 'সহজ বিল') }}</h3>
                    <p>{{ $t('One fixed monthly price, a receipt for every payment, pay by bKash, Nagad or cash, and pay in advance to keep a balance.', 'প্রতি মাসে একই দাম, প্রতিটি পেমেন্টের রসিদ, বিকাশ, নগদ বা ক্যাশে পরিশোধ, আর চাইলে অগ্রিম টাকা জমা রাখতে পারবেন।') }}</p>
                </article>
                <article class="feat">
                    <span class="ic" style="background:var(--green)"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>
                    <h3>{{ $t('SMS reminders', 'এসএমএস রিমাইন্ডার') }}</h3>
                    <p>{{ $t('Get a text before your bill is due and a confirmation when we receive your payment.', 'বিল দেওয়ার আগে এসএমএস পাবেন, আর টাকা জমা হলে নিশ্চিতকরণ এসএমএস।') }}</p>
                </article>
                <article class="feat">
                    <span class="ic" style="background:var(--coral)"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0"/><circle cx="12" cy="20" r="1"/></svg></span>
                    <h3>{{ $t('Wi-Fi hotspot', 'ওয়াই-ফাই হটস্পট') }}</h3>
                    <p>{{ $t('Affordable hotspot access in market areas, with speed options for phones and laptops on the move.', 'বাজার এলাকায় কম খরচে হটস্পট, মোবাইল আর ল্যাপটপের জন্য বিভিন্ন স্পিডের অপশন।') }}</p>
                </article>
                <article class="feat">
                    <span class="ic" style="background:var(--navy)"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></span>
                    <h3>{{ $t('Fair and secure', 'নিরাপদ সংযোগ') }}</h3>
                    <p>{{ $t('Your connection is tied to your own account and devices, so nobody else can use what you pay for.', 'সংযোগ আপনার নিজের অ্যাকাউন্ট আর ডিভাইসের সাথে যুক্ত, তাই আপনার টাকার ইন্টারনেট অন্য কেউ চালাতে পারবে না।') }}</p>
                </article>
            </div>
        </div>
    </section>

    {{-- SUPPORT: what happens after you call (ticket SMS, technician with map, line watch) --}}
    <section class="block" id="support" style="padding-top:0">
        <div class="wrap">
            <div class="head center reveal">
                <span class="eyebrow"><i></i>{{ $t('Support', 'সাপোর্ট') }}</span>
                <h2>{{ $t('From your call to "fixed", you always know where it stands', 'কল থেকে সমাধান পর্যন্ত, সব সময় জানবেন কী হচ্ছে') }}</h2>
                <p>{{ $t(
                    'No more calling again and again to ask. Each step comes to your phone as an SMS.',
                    'বারবার ফোন করে খোঁজ নিতে হবে না। প্রতিটি ধাপ এসএমএসে আপনার মোবাইলে চলে আসবে।'
                ) }}</p>
            </div>

            <div class="sp-grid reveal">
                <div class="sp-flow">
                    <div class="sp-item">
                        <span class="ic" style="background:var(--brand)"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg></span>
                        <div>
                            <h3>{{ $t('You call or message us', 'আপনি কল বা মেসেজ করেন') }}</h3>
                            <p>{{ $t('Phone or WhatsApp. Your complaint gets a ticket number and an SMS confirms it.', 'ফোন বা হোয়াটসঅ্যাপে। অভিযোগের একটি টিকেট নম্বর হয়, আর এসএমএসে নিশ্চিত করা হয়।') }}</p>
                        </div>
                    </div>
                    <div class="sp-item">
                        <span class="ic" style="background:var(--sky)"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                        <div>
                            <h3>{{ $t('A technician is assigned', 'টেকনিশিয়ান ঠিক করা হয়') }}</h3>
                            <p>{{ $t('You get their name, phone number and the time we promise to fix it by, 1 to 2 hours depending on the problem.', 'টেকনিশিয়ানের নাম, ফোন নম্বর আর কতক্ষণের মধ্যে সমাধান হবে তা জানানো হয়, সমস্যা অনুযায়ী ১ থেকে ২ ঘণ্টা।') }}</p>
                        </div>
                    </div>
                    <div class="sp-item">
                        <span class="ic" style="background:var(--orange)"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></span>
                        <div>
                            <h3>{{ $t('They come straight to you', 'সরাসরি আপনার কাছে আসেন') }}</h3>
                            <p>{{ $t('Our technicians have your ticket, address and map on their phone, so nobody has to call you for directions twice.', 'টেকনিশিয়ানের মোবাইলেই আপনার টিকেট, ঠিকানা আর ম্যাপ থাকে, তাই রাস্তা জানতে বারবার ফোন করতে হয় না।') }}</p>
                        </div>
                    </div>
                    <div class="sp-item">
                        <span class="ic" style="background:var(--green)"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></span>
                        <div>
                            <h3>{{ $t('Fixed, and you hear what was done', 'সমাধান, সাথে কী করা হলো তা জানবেন') }}</h3>
                            <p>{{ $t('When the ticket is closed, the SMS says in plain words what was fixed.', 'টিকেট বন্ধ হলে এসএমএসে সহজ ভাষায় জানানো হয় কী ঠিক করা হয়েছে।') }}</p>
                        </div>
                    </div>
                </div>

                <div class="sp-phone" aria-hidden="true">
                    <div class="sp-screen">
                        <div class="sp-top"><i>C</i><span><b>Carnival Internet</b><small>{{ $t('SMS', 'এসএমএস') }}</small></span></div>
                        <div class="sp-msg">আপনার অভিযোগ (#১২৪৫) গ্রহণ করা হয়েছে। শীঘ্রই সমাধান করা হবে।<time>10:02 AM</time></div>
                        <div class="sp-msg">আপনার টিকেট (#১২৪৫) ১ ঘন্টার মধ্যে সমাধান করা হবে।
👨‍🔧 টেকনিশিয়ান: রফিক
📞 ০১৭XX-XXXXXX<time>10:06 AM</time></div>
                        <div class="sp-msg">আপনার লাইনের প্যাচ কর্ড বদলে দেওয়া হয়েছে, ইন্টারনেট এখন ঠিক আছে। টিকেট (#১২৪৫)। ধন্যবাদ।<time>10:48 AM</time></div>
                    </div>
                </div>
            </div>

            <div class="sp-alert reveal">
                <span class="ic"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v4M12 18v4M4.9 4.9l2.8 2.8M16.3 16.3l2.8 2.8M2 12h4M18 12h4"/><circle cx="12" cy="12" r="3"/></svg></span>
                <div>
                    <h3>{{ $t('Whole area offline? We notice at once', 'পুরো এলাকায় নেট নেই? আমরা সাথে সাথে বুঝে যাই') }}</h3>
                    <p>{{ $t(
                        'When several homes in one area report "no internet" within a short time, our team is alerted right away and checks the main line first, so everyone is back online sooner.',
                        'অল্প সময়ের মধ্যে একই এলাকার কয়েকটি বাসা থেকে "নেট নেই" অভিযোগ এলে আমাদের টিম সাথে সাথে সতর্কবার্তা পায় এবং আগে মূল লাইন চেক করে, তাই সবাই দ্রুত আবার অনলাইনে ফেরেন।'
                    ) }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- PACKAGES --}}
    <section class="block pk-band" id="packages">
        <span class="splash" style="width:380px;height:380px;background:var(--brand);left:-120px;top:-80px"></span>
        <span class="splash" style="width:320px;height:320px;background:var(--orange);right:-80px;bottom:-60px"></span>
        <div class="wrap">
            <div class="head center reveal">
                <span class="eyebrow"><i></i>{{ $t('Packages', 'প্যাকেজ') }}</span>
                <h2>{{ $t('Choose the package that fits your home', 'আপনার বাসার জন্য মানানসই প্যাকেজ বেছে নিন') }}</h2>
                <p>{{ $t(
                    'All prices are per month. Installation and router setup are explained when you call, with no hidden charges.',
                    'সব দাম মাসিক। সংযোগ ও রাউটার সেটআপের খরচ কল করলেই জানিয়ে দেওয়া হয়, কোনো লুকানো চার্জ নেই।'
                ) }}</p>
            </div>

            @if ($packages->isNotEmpty())
                <div class="packages reveal">
                    @foreach ($packages as $i => $pkg)
                        <article class="pk {{ $i === $hotIndex ? 'hot' : '' }}">
                            @if ($i === $hotIndex)<span class="tag">{{ $t('Most popular', 'সবচেয়ে জনপ্রিয়') }}</span>@endif
                            <h3>{{ $t($pkg->title, $bnNum($pkg->title)) }}</h3>
                            <div class="price">
                                <span class="l-en">৳{{ number_format($pkg->price) }}<small>/ month</small></span>
                                <span class="l-bn">৳{{ $bnNum(number_format($pkg->price)) }}<small>/ মাস</small></span>
                            </div>
                            <p class="desc">
                                @if ($pkg->descriptoin)
                                    {{ $pkg->descriptoin }}
                                @else
                                    {{ $t('Unlimited usage, home support and SMS bill reminders.', 'আনলিমিটেড ব্যবহার, বাসায় গিয়ে সাপোর্ট আর এসএমএসে বিলের রিমাইন্ডার।') }}
                                @endif
                            </p>
                            <a class="btn {{ $i === $hotIndex ? 'btn-brand' : '' }}" href="tel:{{ $phone }}">{{ $t('Get this package', 'এই প্যাকেজ নিন') }}</a>
                        </article>
                    @endforeach
                </div>
                <p class="pk-note">
                    <span class="l-en">Call <strong>{{ $phone }}</strong> to check availability at your address.</span>
                    <span class="l-bn">আপনার ঠিকানায় সংযোগ পাওয়া যাবে কিনা জানতে কল করুন <strong>{{ $phoneBn }}</strong></span>
                </p>
            @else
                <div class="pk-empty reveal">
                    <h3 style="font-size:24px">{{ $t('Packages for every home and shop', 'প্রতিটি বাসা ও দোকানের জন্য প্যাকেজ') }}</h3>
                    <p style="color:#B9C1DC;max-width:46ch">{{ $t('Call us and we will suggest the right speed for your family or business, with current prices.', 'কল করুন, আপনার পরিবার বা ব্যবসার জন্য সঠিক স্পিড আর বর্তমান দাম জানিয়ে দেব।') }}</p>
                    <a class="btn btn-brand" href="tel:{{ $phone }}">{{ $t('Call ' . $phone, 'কল করুন ' . $phoneBn) }}</a>
                </div>
            @endif
        </div>
    </section>

    {{-- HOW TO CONNECT --}}
    <section class="block" id="connect">
        <div class="wrap">
            <div class="head center reveal">
                <span class="eyebrow"><i></i>{{ $t('Get connected', 'সংযোগ নিন') }}</span>
                <h2>{{ $t('Three steps to a new connection', 'তিন ধাপে নতুন সংযোগ') }}</h2>
                <p>{{ $t('Most homes in our area are online within a day or two of calling us.', 'কল করার এক-দুই দিনের মধ্যেই বেশিরভাগ বাসায় সংযোগ চালু হয়ে যায়।') }}</p>
            </div>
            <div class="steps reveal">
                <div class="step"><div class="n">{{ $t('1', '১') }}</div>
                    <h3>{{ $t('Call or visit us', 'কল করুন বা অফিসে আসুন') }}</h3>
                    <p>{{ $t('Tell us your address and pick a package. Your booking is registered and an SMS confirms it.', 'ঠিকানা জানিয়ে একটি প্যাকেজ বেছে নিন। আপনার বুকিং নথিভুক্ত হয় আর এসএমএসে নিশ্চিত করা হয়।') }}</p></div>
                <div class="step"><div class="n">{{ $t('2', '২') }}</div>
                    <h3>{{ $t('Technician visit', 'টেকনিশিয়ান আসবে') }}</h3>
                    <p>{{ $t('Our technician runs the cable, sets up the router and tests the speed with you.', 'আমাদের টেকনিশিয়ান ক্যাবল টেনে রাউটার সেট করবে আর আপনার সামনেই স্পিড পরীক্ষা করবে।') }}</p></div>
                <div class="step"><div class="n">{{ $t('3', '৩') }}</div>
                    <h3>{{ $t('Start browsing', 'ইন্টারনেট চালান') }}</h3>
                    <p>{{ $t('An SMS tells you the moment your connection is live. Pay monthly by bKash, Nagad, at the office or to our collector.', 'সংযোগ চালু হলেই এসএমএসে জানিয়ে দেওয়া হয়। মাসিক বিল দিন বিকাশ, নগদ, অফিসে বা আমাদের কালেক্টরের কাছে।') }}</p></div>
            </div>
        </div>
    </section>

    {{-- HOTSPOT + COVERAGE --}}
    <section class="wrap reveal" style="padding-bottom:104px">
        <div class="split">
            <div class="panel p-hot">
                <svg class="rings" viewBox="0 0 100 100" aria-hidden="true"><g fill="none" stroke="#fff" stroke-width="3"><circle cx="50" cy="50" r="15"/><circle cx="50" cy="50" r="28"/><circle cx="50" cy="50" r="41"/></g></svg>
                <span class="eyebrow" style="color:#fff"><i style="box-shadow:12px 0 0 var(--yellow),24px 0 0 #fff"></i>{{ $t('Carnival Wi-Fi', 'কার্নিভাল ওয়াই-ফাই') }}</span>
                <h3>{{ $t('Online in the bazar, too', 'বাজারেও থাকুন অনলাইনে') }}</h3>
                <p>{{ $t(
                    'Our hotspot zones cover busy market areas. Buy a hotspot plan, connect your phone and keep browsing while you shop or work.',
                    'ব্যস্ত বাজার এলাকায় আমাদের হটস্পট জোন আছে। একটি হটস্পট প্ল্যান নিন, মোবাইল কানেক্ট করুন, কেনাকাটা বা কাজের ফাঁকেও ইন্টারনেট চালান।'
                ) }}</p>
                <div><a class="btn" style="background:#fff;color:var(--brand)" href="tel:{{ $phone }}">{{ $t('Ask about hotspot plans', 'হটস্পট প্ল্যান জানুন') }}</a></div>
            </div>
            <div class="panel p-cov">
                <span class="eyebrow"><i></i>{{ $t('Coverage', 'সেবা এলাকা') }}</span>
                <h3 style="color:var(--navy)">{{ $t('Where we serve', 'আমরা যেখানে সেবা দিই') }}</h3>
                <p>{{ $t(
                    'Based in Paschim Bazar, Bakshiganj, Jamalpur. We are expanding street by street, so call us even if your area is not listed.',
                    'আমাদের অফিস পশ্চিম বাজার, বকশীগঞ্জ, জামালপুর। আমরা প্রতিনিয়ত নতুন এলাকায় সংযোগ বাড়াচ্ছি, তাই তালিকায় আপনার এলাকা না থাকলেও কল করুন।'
                ) }}</p>
                <div class="chips">
                    @forelse ($areas as $area)
                        <span>{{ $area }}</span>
                    @empty
                        <span>{{ $t('Paschim Bazar', 'পশ্চিম বাজার') }}</span>
                        <span>{{ $t('Bakshiganj', 'বকশীগঞ্জ') }}</span>
                        <span>{{ $t('Jamalpur', 'জামালপুর') }}</span>
                    @endforelse
                </div>
            </div>
        </div>
    </section>

    {{-- CONTACT --}}
    <section class="wrap reveal" id="contact" style="padding-bottom:40px">
        <div class="cta">
            <div>
                <span class="eyebrow"><i></i>{{ $t('Contact', 'যোগাযোগ') }}</span>
                <h2 style="margin-top:16px">{{ $t('Ready to get connected?', 'সংযোগ নিতে প্রস্তুত?') }}</h2>
                <p>{{ $t(
                    'Call us for a new connection, a package change or any problem with your internet. We are happy to help.',
                    'নতুন সংযোগ, প্যাকেজ পরিবর্তন বা ইন্টারনেটের যেকোনো সমস্যায় আমাদের কল করুন। আমরা সাহায্য করতে প্রস্তুত।'
                ) }}</p>
            </div>
            <div class="contact-list">
                <a class="citem" href="tel:{{ $phone }}">
                    <span class="ic" style="background:var(--brand)"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg></span>
                    <span><small>{{ $t('Phone', 'ফোন') }}</small><b>{{ $t($phone, $phoneBn) }}</b></span>
                </a>
                <a class="citem" href="https://wa.me/88{{ $phone }}" target="_blank" rel="noopener">
                    <span class="ic" style="background:#1FA855"><svg width="20" height="20" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.6.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.3-.4.8-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7a2.8 2.8 0 0 0 1.8-1.3 2.3 2.3 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg></span>
                    <span><small>{{ $t('WhatsApp', 'হোয়াটসঅ্যাপ') }}</small><b>{{ $t('Message us', 'মেসেজ করুন') }}</b></span>
                </a>
                <div class="citem">
                    <span class="ic" style="background:var(--sky)"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></span>
                    <span><small>{{ $t('Office', 'অফিস') }}</small><b>{{ $t('Paschim Bazar, Bakshiganj, Jamalpur', 'পশ্চিম বাজার, বকশীগঞ্জ, জামালপুর') }}</b></span>
                </div>
            </div>
        </div>
    </section>
</main>

<footer>
    <div class="wrap foot">
        <img src="{{ asset('img/logo.png') }}" alt="Carnival">
        <span>
            <span class="l-en">© {{ date('Y') }} Carnival Internet. All rights reserved.</span>
            <span class="l-bn">© {{ $bnNum(date('Y')) }} কার্নিভাল ইন্টারনেট। সর্বস্বত্ব সংরক্ষিত।</span>
        </span>
        <a href="{{ Route::has('login') ? route('login') : '#' }}">{{ $t('Staff login', 'স্টাফ লগইন') }}</a>
    </div>
</footer>

<script>
(function () {
    var nav = document.getElementById('nav');
    function onScroll() { nav.classList.toggle('scrolled', window.scrollY > 8); }
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

    // Language toggle: quick fade, swap, fade back. Choice is remembered on this device.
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

    // Blocks below the fold settle into place; they are visible the whole time.
    if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        var els = [].slice.call(document.querySelectorAll('.reveal')).filter(function (el) {
            return el.getBoundingClientRect().top > window.innerHeight;
        });
        els.forEach(function (el) { el.classList.add('pre'); });
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) { e.target.classList.remove('pre'); io.unobserve(e.target); }
            });
        }, { rootMargin: '0px 0px -8% 0px' });
        els.forEach(function (el) { io.observe(el); });
    }
})();
</script>
</body>
</html>
