<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#13224F">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'আমার বিল')</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{--navy:#13224F;--brand:#E5267B;--brand-d:#B81860;--ink:#16203D;--muted:#5D6784;--line:#E2E6F0;--bg:#F4F6FB;--ok:#137A3E;--bad:#B4232C}
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.55 'Hind Siliguri',system-ui,sans-serif;-webkit-text-size-adjust:100%}
        [hidden]{display:none!important}
        a{color:var(--brand-d)}
        .top{background:var(--navy);color:#fff}
        .top-in{max-width:640px;margin:0 auto;padding:12px 16px;display:flex;align-items:center;gap:12px}
        .top img{height:38px;max-width:120px;object-fit:contain;background:#fff;border-radius:9px;padding:4px 7px}
        .top b{flex:1;min-width:0;font-weight:600;font-size:17px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .top button{background:transparent;border:1px solid rgba(255,255,255,.4);color:#fff;border-radius:9px;padding:7px 13px;font:600 14px/1.3 inherit;font-family:inherit;cursor:pointer}
        main{max-width:640px;margin:0 auto;padding:16px 16px 48px}
        .card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px;margin-bottom:16px}
        h1{font-size:23px;line-height:1.35;margin:0 0 6px}
        h2{font-size:18.5px;line-height:1.4;margin:0 0 12px}
        p{margin:0 0 10px}
        .muted{color:var(--muted);font-size:14.5px}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:10px 20px;border-radius:11px;border:0;background:var(--brand);color:#fff;font-family:inherit;font-weight:600;font-size:16.5px;text-decoration:none;cursor:pointer}
        .btn:disabled{opacity:.6}
        .btn.full{width:100%}
        .btn.line{background:#fff;color:var(--navy);border:1.5px solid var(--line)}
        .link{background:none;border:0;padding:8px 0;color:var(--brand-d);font-family:inherit;font-weight:600;font-size:15px;cursor:pointer;text-decoration:underline}
        label.f{display:block;font-weight:600;margin-bottom:6px}
        .in{width:100%;min-height:50px;border:1.5px solid #C6CDDF;border-radius:11px;padding:10px 14px;font-family:inherit;font-size:18px;color:var(--ink);background:#fff}
        .in:focus,.btn:focus-visible,summary:focus-visible,.link:focus-visible,.top button:focus-visible,a:focus-visible{outline:3px solid #9DB8F5;outline-offset:1px}
        textarea.in{font-size:16px;min-height:84px}
        .err{background:#FDEEEF;color:var(--bad);border-radius:10px;padding:10px 13px;margin-bottom:14px;font-weight:500}
        .good{background:#E9F7EF;color:var(--ok);border-radius:10px;padding:10px 13px;margin-bottom:14px;font-weight:500}
        @yield('css')
    </style>
</head>
<body>
@yield('body')
@yield('js')
</body>
</html>
