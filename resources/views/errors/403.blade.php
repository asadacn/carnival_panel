<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>No access | Carnival Easy Panel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@700;800&family=Plus+Jakarta+Sans:wght@400;600;700&family=Hind+Siliguri:wght@500;600&display=swap" rel="stylesheet">
    <style>
        :root{--ink:#0F1B3D;--muted:#5A6482;--line:#E3E6F0;--brand:#E5267B;--navy:#13224F;--bg:#F6F7FB}
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--bg);color:var(--ink);font:400 16px/1.6 "Plus Jakarta Sans","Segoe UI",system-ui,sans-serif;padding:24px}
        .card{background:#fff;border:1px solid var(--line);border-radius:24px;padding:44px 36px;max-width:480px;width:100%;text-align:center;box-shadow:0 24px 60px -30px rgba(15,27,61,.35);display:grid;gap:16px;justify-items:center}
        .lock{width:84px;height:84px;border-radius:24px;background:linear-gradient(135deg,var(--brand),#F7931E);display:grid;place-items:center;color:#fff;box-shadow:0 16px 30px -14px rgba(229,38,123,.8)}
        .code{font:700 13px/1 "Plus Jakarta Sans",sans-serif;letter-spacing:.14em;color:var(--brand);text-transform:uppercase}
        h1{font:800 30px/1.15 "Outfit",sans-serif;margin:0;color:var(--navy)}
        p{margin:0;color:var(--muted)}
        .bn{font-family:"Hind Siliguri",sans-serif;font-weight:600;color:var(--ink)}
        .row{display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:8px}
        a{display:inline-flex;align-items:center;gap:8px;padding:12px 20px;border-radius:12px;font-weight:700;text-decoration:none;font-size:15px}
        .pri{background:var(--brand);color:#fff}
        .sec{border:1.5px solid var(--line);color:var(--ink);background:#fff}
    </style>
</head>
<body>
    <main class="card">
        <span class="lock" aria-hidden="true">
            <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1.2" fill="currentColor"/></svg>
        </span>
        <span class="code">403 · No access</span>
        <h1>This page is not for your role</h1>
        <p>{{ $exception->getMessage() ?: 'Your account does not have access to this page.' }} If you need it for your work, ask an admin to change your role.</p>
        <p class="bn">এই পেজটি আপনার রোলের জন্য খোলা নেই। দরকার হলে অ্যাডমিনকে জানান।</p>
        <div class="row">
            @auth
                <a class="pri" href="{{ route(\App\Support\Roles::homeRoute(auth()->user())) }}">@can('dashboard.view') Go to dashboard @else Go to my page @endcan</a>
            @else
                <a class="pri" href="{{ route('login') }}">Sign in</a>
            @endauth
            <a class="sec" href="javascript:history.back()">Go back</a>
        </div>
    </main>
</body>
</html>
