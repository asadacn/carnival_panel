@extends('layouts.app')

@section('title', 'My collection')

@section('content')
@if (!$ready)
<div class="mc-page"><p class="mc-card">এখনো চালু হয়নি। অফিসকে জানান।</p></div>
@else
@php
    $tk = fn ($v) => '৳' . \App\Services\PaymentGuide::money((float) $v);
    $day = fn ($d) => $d ? $d->copy()->locale('bn')->translatedFormat('j F') : '';
    $tomorrow = now()->addDay()->toDateString();
    $areas = $rows->pluck('area')->filter()->unique()->sort()->values();
    $list = $tab === 'today' ? [] : ['list' => $tab];
@endphp
<div class="mc-page">
    <header class="mc-head">
        <div><span>আপনার হাতে আছে</span><b>{{ $tk($hand) }}</b></div>
        <div><span>আজ তুলেছেন</span><b>{{ $tk($done->sum('amount')) }}</b><small>{{ $done->count() }} জন</small></div>
    </header>

    @if (session('mc_ok'))<div class="mc-flash" role="status">{{ session('mc_ok') }}</div>@elseif ($saved && !session('mc_bad') && !$errors->any())<div class="mc-flash" role="status">{{ optional($saved->client)->name }}: {{ $tk($saved->amount) }} জমা হয়েছে।</div>@endif
    @if (session('mc_bad'))<div class="mc-flash is-bad" role="alert">{{ session('mc_bad') }}</div>@endif
    @if ($errors->any())<div class="mc-flash is-bad" role="alert">{{ $errors->first() }}</div>@endif

    <nav class="mc-tabs" aria-label="তালিকা">
        @foreach ($tabs as $key => $t)
            <a href="{{ route('collection.mine', $key === 'today' ? [] : ['list' => $key]) }}" @if ($tab === $key) class="is-on" aria-current="page" @endif>{{ $t['label'] }} <b>{{ $t['count'] }}</b></a>
        @endforeach
    </nav>

    @if ($rows->isNotEmpty())
        <div class="mc-tools">
            <input type="search" id="mcSearch" placeholder="নাম, আইডি, ফোন বা ঠিকানা" aria-label="খুঁজুন">
            @if ($areas->count() > 1)<select id="mcArea" aria-label="এলাকা"><option value="">সব এলাকা</option>@foreach ($areas as $a)<option>{{ $a }}</option>@endforeach</select>@endif
            @if ($rows->contains(fn ($r) => $r['at']))<button type="button" class="mc-btn" id="mcNear">কাছেরটা আগে</button>@endif
        </div>
        <p class="mc-muted mc-sum">{{ $rows->count() }} জনের কাছে মোট {{ $tk($total) }}</p>
    @endif

    <div id="mcList">
    @forelse ($rows as $r)
        @php $c = $r['client']; $phone = preg_replace('/[^\d+]/', '', (string) $c->contact); @endphp
        <article class="mc-card" data-find="{{ Str::lower($c->name . ' ' . $c->username . ' ' . $c->contact . ' ' . $c->address) }}" data-area="{{ $r['area'] }}" data-place="{{ route('collection.location', $c->id) }}" @if ($r['at']) data-at="{{ $r['at'][0] }},{{ $r['at'][1] }}" @endif>
            <div class="mc-top">
                <div>
                    <h2>{{ $c->name }}</h2>
                    <p class="mc-muted">{{ $c->username }}</p>
                </div>
                <strong>{{ $tk($r['due']) }}</strong>
            </div>
            <p>{{ $c->address ?: 'ঠিকানা লেখা নেই' }} <span class="mc-far"></span></p>
            <p class="mc-muted">{{ $r['bills']->map(fn ($b) => \Carbon\Carbon::create($b->year, $b->month, 1)->locale('bn')->translatedFormat('F'))->implode(', ') }} মাসের বিল@if ($r['overdue']), <span class="mc-late">{{ $r['overdue'] }} দিন পার</span>@elseif ($r['due_on']), শেষ তারিখ {{ $day($r['due_on']) }}@endif</p>
            @if ($r['call'])<p class="mc-said">{{ $r['broken'] ? $day($r['call']->next_on) . ' টাকা দেবে বলেছিল' : ((\App\Services\FieldCollections::ANSWERS[$r['call']->result] ?? $r['call']->label()) . ', ' . $day($r['call']->next_on)) }}@if ($r['call']->note): {{ $r['call']->note }}@endif</p>@endif
            <div class="mc-acts">
                @if ($phone)<a class="mc-btn" href="tel:{{ $phone }}"><i class="fas fa-phone" aria-hidden="true"></i> কল</a>@endif
                @if ($r['at'])<a class="mc-btn" data-map target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination={{ $r['at'][0] }},{{ $r['at'][1] }}"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> ম্যাপ</a>@endif
                <button type="button" class="mc-btn" data-open="visit" aria-expanded="false">টাকা পাইনি</button>
                <button type="button" class="mc-btn is-main" data-open="pay" aria-expanded="false">টাকা নিলাম</button>
            </div>
            <button type="button" class="mc-place" data-locate><i class="fas fa-crosshairs" aria-hidden="true"></i> <span>{{ $r['at'] ? 'লোকেশন ভুল? বাসায় দাঁড়িয়ে আবার সেভ করুন' : 'আমি বাসায় আছি: লোকেশন সেভ করুন' }}</span></button>
            <p class="mc-place-say" role="status" hidden></p>
            <form method="POST" action="{{ route('collection.pay', $c->id) }}" class="mc-form" data-form="pay" data-name="{{ $c->name }}" data-due="{{ $r['due'] }}" hidden>
                @csrf
                <input type="hidden" name="token" value="{{ Str::uuid() }}">
                @if ($list)<input type="hidden" name="list" value="{{ $tab }}">@endif
                <label>কত টাকা নিলেন<input type="number" name="amount" value="{{ $r['due'] }}" min="1" step="0.01" inputmode="decimal" required></label>
                <p class="mc-muted" data-rest aria-live="polite"></p>
                <label class="mc-check" data-extra hidden><input type="checkbox" name="extra" value="1"> বাড়তি টাকা অগ্রিম হিসেবে থাকবে</label>
                <button class="mc-btn is-main is-full">জমা করুন</button>
                <p class="mc-muted">শুধু নগদ টাকার জন্য। বিকাশ বা নগদে দিলে ক্লায়েন্ট পোর্টালে TrxID জমা দেবে।</p>
            </form>
            <form method="POST" action="{{ route('collection.visit', $c->id) }}" class="mc-form" data-form="visit" hidden>
                @csrf
                @if ($list)<input type="hidden" name="list" value="{{ $tab }}">@endif
                <label>কী হয়েছে<select name="result" required>@foreach (\App\Services\FieldCollections::ANSWERS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
                <label>আবার কবে যাবেন<input type="date" name="next_on" value="{{ $tomorrow }}" min="{{ now()->toDateString() }}" max="{{ now()->addDays(90)->toDateString() }}" required></label>
                <label>নোট<input type="text" name="note" maxlength="255"></label>
                <button class="mc-btn is-main is-full">লিখে রাখুন</button>
            </form>
        </article>
    @empty
        <p class="mc-card">{{ $tabs->sum('count') ? 'এই তালিকায় কেউ নেই।' : 'আপনার কোনো ক্লায়েন্টের বিল বাকি নেই। ক্লায়েন্ট না পেলে অফিসকে বলুন আপনার নামে দিতে।' }}</p>
    @endforelse
    </div>
    <p class="mc-card" id="mcNone" hidden>কেউ মেলেনি।</p>

    @if ($done->isNotEmpty())
        <section class="mc-card">
            <h2>আজ যাদের টাকা নিয়েছেন</h2>
            <ul class="mc-lines">@foreach ($done as $d)<li><span>{{ optional($d->client)->name }}<small>{{ $d->created_at->format('h:i A') }}</small></span><b>{{ $tk($d->amount) }}</b></li>@endforeach</ul>
            <p class="mc-muted">ভুল হলে অফিসকে জানান, অফিস ঠিক করে দেবে।</p>
        </section>
    @endif
    @if ($given->isNotEmpty())
        <section class="mc-card">
            <h2>অফিসে জমা দিয়েছেন</h2>
            <ul class="mc-lines">@foreach ($given as $g)<li><span>{{ $day($g->created_at) }}<small>নিয়েছেন {{ optional($g->receiver)->name }}</small></span><b>{{ $tk($g->amount) }}</b></li>@endforeach</ul>
        </section>
    @endif
</div>
<style>
    .mc-page{max-width:680px;margin:0 auto;font-family:"Hind Siliguri","Plus Jakarta Sans",sans-serif;font-size:16px;line-height:1.5;color:var(--cv-ink)}
    .mc-page p{margin:0}.mc-muted,.mc-page small{color:var(--cv-muted);font-size:14.5px}
    .mc-head{display:grid;grid-template-columns:1fr 1fr;gap:12px;background:#13224F;color:#fff;border-radius:16px;padding:16px 18px;margin-bottom:12px}
    .mc-head span,.mc-head b,.mc-head small{display:block}.mc-head span,.mc-page .mc-head small{color:#C4CCE6;font-size:14.5px}.mc-head b{font-size:28px;line-height:1.2;font-weight:700}
    .mc-flash{padding:12px 15px;border-radius:12px;margin-bottom:12px;background:#EAF8F0;color:#137A3E;font-weight:600}.mc-flash.is-bad{background:#FFF1F0;color:#A12A1D}
    .mc-tabs{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px}
    .mc-tabs a{text-align:center;padding:10px 6px;border-radius:11px;border:1px solid var(--cv-line);background:#fff;font-weight:600;color:var(--cv-ink);text-decoration:none!important}
    .mc-tabs a.is-on{border-color:var(--cv-brand);box-shadow:inset 0 0 0 1px var(--cv-brand)}
    .mc-tools{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:8px}.mc-tools input{flex:1 1 200px}.mc-sum{margin-bottom:10px!important}
    .mc-page input:not([type=checkbox]):not([type=hidden]),.mc-page select{min-height:48px;border:1px solid #C9CFDF;border-radius:11px;padding:8px 13px;font-size:16px;font-family:inherit;background:#fff;color:var(--cv-ink)}
    .mc-card{display:grid;gap:8px;background:#fff;border:1px solid var(--cv-line);border-radius:16px;padding:15px 16px;margin-bottom:12px!important;overflow-wrap:anywhere}
    .mc-card[hidden],.mc-form[hidden],.mc-check[hidden]{display:none!important}
    .mc-card h2{font-size:18px;font-weight:700;margin:0;color:var(--cv-ink);font-family:inherit}
    .mc-top{display:flex;justify-content:space-between;gap:12px}.mc-top strong{font-size:22px;white-space:nowrap}
    .mc-late{color:#B4232C;font-weight:600}.mc-said{background:#FFF6E0;color:#6B4A00;border-radius:9px;padding:7px 11px}.mc-far{color:var(--cv-muted);white-space:nowrap}
    .mc-acts{display:flex;flex-wrap:wrap;gap:8px}.mc-acts .mc-btn{flex:1 1 auto}
    .mc-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:46px;padding:0 14px;border-radius:11px;border:1px solid #C9CFDF;background:#fff;font-family:inherit;font-weight:600;font-size:15.5px;color:var(--cv-ink)!important;text-decoration:none!important}
    .mc-btn.is-main{background:var(--cv-brand);border-color:var(--cv-brand);color:#fff!important}.mc-btn.is-full{width:100%}.mc-btn:disabled{opacity:.6}
    .mc-place{display:inline-flex;align-items:center;gap:7px;justify-self:start;min-height:44px;padding:0;border:0;background:none;font-family:inherit;font-weight:600;font-size:15px;line-height:1.35;text-align:left;color:var(--cv-brand-d,#B81860)}.mc-place:disabled{opacity:.6}
    .mc-place-say{color:#137A3E;font-weight:600}.mc-place-say.is-bad{color:#B4232C}.mc-place-say[hidden]{display:none}
    .mc-form{display:grid;gap:10px;border-top:1px solid var(--cv-line);padding-top:12px;margin:4px 0 0}
    .mc-form label{margin:0;font-weight:600;color:var(--cv-ink)}.mc-form label>input:not([type=checkbox]),.mc-form label>select{display:block;width:100%;margin-top:4px}
    .mc-check{display:flex;align-items:center;gap:9px}.mc-check input{width:22px;height:22px;accent-color:var(--cv-brand)}
    .mc-lines{list-style:none;margin:0;padding:0}.mc-lines li{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-top:1px solid var(--cv-line)}.mc-lines li:first-child{border-top:0}.mc-lines small{display:block}
</style>
<script src="{{ asset('js/locate.js') }}?v={{ \App\Support\AssetVersion::current() }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('mcList'), cards = [].slice.call(list.querySelectorAll('article')), money = function (n) { return '৳' + (Math.round(n * 100) / 100).toLocaleString('en-IN'); };
    var search = document.getElementById('mcSearch'), area = document.getElementById('mcArea'), near = document.getElementById('mcNear');
    function filter() {
        var words = search.value.toLowerCase().trim().split(/\s+/), shown = 0;
        cards.forEach(function (c) {
            c.hidden = !(words.every(function (w) { return c.dataset.find.indexOf(w) !== -1; }) && (!area || !area.value || c.dataset.area === area.value));
            if (!c.hidden) shown++;
        });
        document.getElementById('mcNone').hidden = shown > 0;
    }
    if (search) search.addEventListener('input', filter);
    if (area) area.addEventListener('change', filter);
    if (near) near.addEventListener('click', function () {
        if (!navigator.geolocation) { alert('এই ফোনে লোকেশন পাওয়া যাচ্ছে না।'); return; }
        near.disabled = true;
        navigator.geolocation.getCurrentPosition(function (p) {
            near.disabled = false;
            var rad = Math.PI / 180, la = p.coords.latitude, ln = p.coords.longitude;
            cards.forEach(function (c) {
                if (!c.dataset.at) { c.km = Infinity; return; }
                var a = c.dataset.at.split(','), x = (a[1] - ln) * rad * Math.cos((+a[0] + la) / 2 * rad), y = (a[0] - la) * rad;
                c.km = Math.sqrt(x * x + y * y) * 6371;
                c.querySelector('.mc-far').textContent = '(' + (c.km < 1 ? Math.round(c.km * 1000) + ' মিটার' : c.km.toFixed(1) + ' কিমি') + ')';
            });
            cards.sort(function (a, b) { return a.km === b.km ? 0 : a.km - b.km; }).forEach(function (c) { list.appendChild(c); });
        }, function () { near.disabled = false; alert('লোকেশন পাওয়া যায়নি। ফোনের লোকেশন চালু করে আবার চাপুন।'); }, { enableHighAccuracy: true, timeout: 12000 });
    });
    list.addEventListener('click', function (e) {
        var b = e.target.closest('[data-open]');
        if (!b) return;
        var card = b.closest('article');
        card.querySelectorAll('[data-form]').forEach(function (f) {
            f.hidden = f.dataset.form !== b.dataset.open || !f.hidden;
            card.querySelector('[data-open="' + f.dataset.form + '"]').setAttribute('aria-expanded', String(!f.hidden));
        });
    });
    var WHY = { insecure: 'এই ফোনে লোকেশন পাওয়া যাচ্ছে না।', blocked: 'লোকেশন বন্ধ করা আছে। ব্রাউজারের সেটিংস থেকে এই সাইটকে লোকেশনের অনুমতি দিন।', none: 'লোকেশন পাওয়া যায়নি। ফোনের GPS চালু করে খোলা জায়গায় আবার চাপুন।' };
    list.addEventListener('click', function (e) {
        var b = e.target.closest('[data-locate]');
        if (!b || b.disabled) return;
        var card = b.closest('article'), label = b.querySelector('span'), before = label.textContent, box = card.querySelector('.mc-place-say');
        if (card.dataset.at && !confirm('আপনি কি এখন ' + card.querySelector('h2').textContent + ' এর বাসায়? আগের লোকেশন বদলে যাবে।')) return;
        function say(text, bad) { b.disabled = false; label.textContent = before; box.textContent = text; box.classList.toggle('is-bad', !!bad); box.hidden = false; }
        b.disabled = true; box.hidden = true; label.textContent = 'লোকেশন খোঁজা হচ্ছে…';
        window.locateMe(function (at) {
            label.textContent = 'সেভ হচ্ছে…';
            fetch(card.dataset.place, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ lat: at.latitude, lng: at.longitude, accuracy: at.accuracy })
            }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, known: r.ok || r.status === 422, d: d }; }); }).then(function (r) {
                if (!r.ok) { say(r.known ? r.d.message : 'সেভ হয়নি। পেজটি আবার খুলে চেষ্টা করুন।', true); return; }
                var map = card.querySelector('[data-map]'), acts = card.querySelector('.mc-acts');
                card.dataset.at = r.d.at.replace(' ', '');
                if (!map) {
                    map = document.createElement('a'); map.className = 'mc-btn'; map.target = '_blank'; map.rel = 'noopener'; map.setAttribute('data-map', '');
                    map.innerHTML = '<i class="fas fa-map-marker-alt" aria-hidden="true"></i> ম্যাপ';
                    acts.insertBefore(map, acts.querySelector('[data-open]'));
                }
                map.href = 'https://www.google.com/maps/dir/?api=1&destination=' + card.dataset.at;
                before = 'লোকেশন ভুল? বাসায় দাঁড়িয়ে আবার সেভ করুন';
                say(r.d.message);
            }).catch(function () { say('ইন্টারনেট নেই, লোকেশন সেভ হয়নি। আবার চাপুন।', true); });
        }, function (why) { say(WHY[why], true); });
    });
    function rest(f) {
        var d = Math.round((parseFloat(f.elements.amount.value || 0) - parseFloat(f.dataset.due)) * 100) / 100, box = f.querySelector('[data-extra]');
        box.hidden = d <= 0; box.querySelector('input').required = d > 0;
        if (d <= 0) box.querySelector('input').checked = false;
        f.querySelector('[data-rest]').textContent = d < 0 ? 'এরপরও বাকি থাকবে ' + money(-d) : (d > 0 ? 'বাকির চেয়ে ' + money(d) + ' বেশি' : '');
    }
    list.addEventListener('input', function (e) { var f = e.target.closest('[data-form="pay"]'); if (f) rest(f); });
    list.addEventListener('submit', function (e) {
        var f = e.target;
        if (f.dataset.form === 'pay' && !confirm(f.dataset.name + '\nনগদ ' + money(parseFloat(f.elements.amount.value)) + ' নিয়েছেন? ক্লায়েন্ট SMS পাবে।')) { e.preventDefault(); return; }
        f.querySelector('button').disabled = true;
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
});
</script>
@endif
@endsection
