@extends('portal.layout')
@php
    $money = fn ($v) => $billing['currency'] . \App\Services\PaymentGuide::money((float) $v);
    $day = fn ($d) => $d ? \Carbon\Carbon::parse($d)->locale('bn')->translatedFormat('j F Y') : '—';
    $month = fn ($b) => \Carbon\Carbon::createFromDate($b->year, $b->month, 1)->locale('bn')->translatedFormat('F Y');
    $billText = ['paid' => 'পরিশোধিত', 'overdue' => 'সময় পার হয়েছে', 'partial' => 'আংশিক পরিশোধ', 'unpaid' => 'বাকি'];
    $methodText = ['cash' => 'নগদ টাকা', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ (Nagad)', 'bank' => 'ব্যাংক', 'other' => 'অন্যান্য', 'advance' => 'অগ্রিম থেকে', 'deposit' => 'জামানত থেকে'];
    $exp = $client->expiration;
    $left = $exp ? (int) now()->startOfDay()->diffInDays($exp->copy()->startOfDay(), false) : null;
    $tel = fn ($p) => preg_replace('/[^\d+]/', '', (string) $p);
    $officePhone = $isp->billing_phone ?: $isp->phone;
    $wa = \App\Services\PaymentGuide::cleanNumber($isp->billing_phone);
    $ticketText = fn ($t) => in_array($t->status, \App\Models\Ticket::STATUS_GROUPS['closed'], true) ? 'সমাধান হয়েছে' : ($t->technician ? 'টেকনিশিয়ান: ' . $t->technician->name : 'অপেক্ষমাণ');
@endphp
@section('css')
        .pick{display:flex;gap:8px;overflow-x:auto;margin:0 -16px 14px;padding:2px 16px}
        .pick a{flex:none;max-width:230px;padding:8px 14px;border-radius:11px;border:1.5px solid var(--line);background:#fff;color:var(--ink);text-decoration:none;font-size:14.5px;line-height:1.35}
        .pick a b,.pick a span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .pick a[aria-current]{border-color:var(--brand);background:#FEF1F7}
        .due{background:var(--navy);color:#fff;border-color:var(--navy)}
        .due .muted{color:#C4CCE6}
        .due strong{display:block;font-size:40px;line-height:1.15;font-weight:700;margin:2px 0 8px}
        .facts{display:grid;grid-template-columns:1fr 1fr;gap:12px 16px;margin:0}
        .facts dt{color:var(--muted);font-size:14px}.facts dd{margin:0;font-weight:600;overflow-wrap:anywhere}
        .late,.list small.late{color:var(--bad)}.fine,.list small.fine{color:var(--ok)}
        .list{list-style:none;margin:0;padding:0}
        .list li{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-top:1px solid var(--line)}
        .list li:first-child{border-top:0;padding-top:0}
        .list small{display:block;color:var(--muted);font-size:13.5px;line-height:1.45}
        .list .r{text-align:right;flex:none}.list b{font-weight:600}
        details.more summary{cursor:pointer;color:var(--brand-d);font-weight:600;padding:10px 0 4px}
        .way{border:1px solid var(--line);border-radius:12px;margin-top:12px;overflow:hidden}
        .way summary{display:flex;align-items:center;gap:12px;padding:14px;cursor:pointer;list-style:none;font-weight:600;font-size:17px}
        .way summary::-webkit-details-marker{display:none}
        .way summary i{width:34px;height:34px;border-radius:9px;background:var(--c);color:#fff;display:grid;place-items:center;font-style:normal;font-weight:700;flex:none}
        .way summary span{flex:1}.way summary small{display:block;font-weight:400;color:var(--muted);font-size:14px}
        .way summary::after{content:"";width:9px;height:9px;border-right:2px solid var(--muted);border-bottom:2px solid var(--muted);transform:rotate(45deg);margin-right:4px}
        .way[open] summary::after{transform:rotate(-135deg)}
        .way-in{padding:0 14px 16px}
        .steps{margin:0 0 16px;padding-left:22px}.steps li{margin-bottom:8px;padding-left:4px}
        .demo{max-width:330px;margin:0 auto 6px;border:1.5px solid var(--line);border-radius:18px;overflow:hidden;background:#fff}
        .demo header{background:var(--c);color:#fff;padding:10px 16px;font-weight:600}
        .demo dl{margin:0;padding:6px 16px 12px}
        .demo dl>div{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px dashed var(--line)}
        .demo dl>div:last-child{border:0}
        .demo dt{font-size:13.5px;color:var(--muted)}.demo dd{margin:0;font-weight:600;font-size:17px;overflow-wrap:anywhere}
        .demo .v{flex:1;min-width:0}
        .copy{flex:none;border:1.5px solid var(--line);background:#fff;border-radius:9px;padding:7px 12px;font-family:inherit;font-weight:600;font-size:14px;color:var(--navy);cursor:pointer}
        .note{background:#FFF6E0;color:#6B4A00;border-radius:10px;padding:11px 13px;font-size:14.5px;margin-top:14px}
        .claims{list-style:none;margin:14px 0 0;padding:0}.claims li{border-top:1px solid var(--line);padding:10px 0}.claims small{display:block;color:var(--muted);font-size:14px}
        #first:focus,#allGood:focus{outline:0}
        .checks{margin:0 0 14px;padding-left:22px}.checks li{margin-bottom:8px;padding-left:4px}
        .two{display:flex;gap:10px;flex-wrap:wrap}.two .btn{flex:1 1 150px}
@endsection
@section('body')
<header class="top"><div class="top-in">
    <img src="{{ $isp->logo_url }}" alt=""><b>{{ $isp->isp_name }}</b>
    <form method="POST" action="{{ route('portal.logout') }}">@csrf<button>লগআউট</button></form>
</div></header>
<main>
    @if ($clients->count() > 1)
        <nav class="pick" aria-label="আপনার সংযোগ">
            @foreach ($clients as $c)
                <a href="{{ route('portal.home', ['c' => $c->id]) }}" @if ($c->id === $client->id) aria-current="page" @endif><b>{{ $c->name }}</b><span class="muted">{{ $c->username ?: 'আইডি অপেক্ষমাণ' }}</span></a>
            @endforeach
        </nav>
    @endif

    <section class="card due">
        @if ($due > 0)
            <span class="muted">মোট বাকি</span>
            <strong>{{ $money($due) }}</strong>
            <p class="muted">{{ $billing['open_count'] }} টি বিল বাকি আছে।</p>
            @if ($guides)<a class="btn" href="#pay">কীভাবে পরিশোধ করবেন</a>@endif
        @else
            <span class="muted">মোট বাকি</span>
            <strong>{{ $money(0) }}</strong>
            <p class="muted">আমাদের হিসাবে এখন কোনো বিল বাকি নেই।</p>
        @endif
    </section>

    <section class="card">
        <h2>{{ $client->name }}</h2>
        <dl class="facts">
            <div><dt>গ্রাহক আইডি</dt><dd>{{ $client->username ?: 'অপেক্ষমাণ' }}</dd></div>
            <div><dt>প্যাকেজ</dt><dd>{{ $client->package ?: '—' }}@if ($billing['package_price']) ({{ $money($billing['package_price']) }})@endif</dd></div>
            <div><dt>মেয়াদ</dt><dd>{{ $day($exp) }}
                @if ($left !== null && !$client->closed_at)<br><span class="{{ $left < 0 ? 'late' : ($left <= 3 ? 'late' : 'fine') }}">{{ $left < 0 ? 'মেয়াদ শেষ' : ($left === 0 ? 'আজ শেষ হবে' : $left . ' দিন বাকি') }}</span>@endif</dd></div>
            @if ($client->closed_at)<div><dt>অবস্থা</dt><dd class="late">সংযোগ বন্ধ</dd></div>
            @elseif ($billing['advance'] > 0)<div><dt>অগ্রিম জমা</dt><dd>{{ $money($billing['advance']) }}</dd></div>@endif
        </dl>
    </section>

    {{-- after a complaint it moves down to where the client is reading --}}
    @if (!$client->closed_at && !$openTicket)@include('portal._place')@endif

    @if ($guides)
    <section class="card" id="pay">
        <h2>বিকাশ বা নগদে বিল পরিশোধ</h2>
        <p class="muted">{{ $isp->isp_name }} গ্রাহকদের জন্য নিয়ম। যেটি ব্যবহার করেন সেটিতে চাপুন।</p>
        @foreach ($guides as $key => $g)
            <details class="way" style="--c:{{ $g['color'] }}" @if ($loop->first) open @endif>
                <summary><i>{{ mb_substr($g['label'], 0, 1) }}</i><span>{{ $g['label'] }} ({{ $g['label_en'] }})<small>{{ $g['button'] }}</small></span></summary>
                <div class="way-in">
                    <ol class="steps">@foreach ($g['steps_text'] as $line)<li>{{ $line }}</li>@endforeach</ol>
                    <div class="demo" role="group" aria-label="নমুনা: যেভাবে লিখবেন">
                        <header>নমুনা: এভাবে লিখবেন</header>
                        <dl>
                            @if ($g['type'] === 'bill_pay')
                                <div><div class="v"><dt>প্রতিষ্ঠান</dt><dd>{{ $g['biller'] }}</dd></div></div>
                            @else
                                <div><div class="v"><dt>নম্বর</dt><dd>{{ $g['number'] }}</dd></div><button type="button" class="copy" data-copy="{{ $g['number'] }}">কপি</button></div>
                            @endif
                            @if ($amount > 0)<div><div class="v"><dt>{{ $due > 0 ? 'টাকা (মোট বাকি)' : 'টাকা (প্যাকেজের মাসিক বিল)' }}</dt><dd>{{ $money($amount) }}</dd></div></div>@endif
                            @if ($client->username)<div><div class="v"><dt>{{ $g['type'] === 'bill_pay' ? 'গ্রাহক আইডি' : 'রেফারেন্স' }}</dt><dd>{{ $client->username }}</dd></div><button type="button" class="copy" data-copy="{{ $client->username }}">কপি</button></div>@endif
                        </dl>
                    </div>
                </div>
            </details>
        @endforeach
        @if ($claims !== null)
        <div id="paid" style="margin-top:20px">
            <h2>টাকা পাঠিয়েছেন? TrxID দিন</h2>
            @if (session('portal_paid'))<div class="good" role="status">{{ session('portal_paid') }}</div>@endif
            @if ($errors->paid->any())<div class="err" role="alert">{{ $errors->paid->first() }}</div>@endif
            <form method="POST" action="{{ route('portal.paid') }}" onsubmit="this.querySelector('button').disabled=true">
                @csrf
                <input type="hidden" name="c" value="{{ $client->id }}">
                @if (count($guides) > 1)
                    <label class="f" for="pmethod">কোথা থেকে পাঠিয়েছেন?</label>
                    <select class="in" id="pmethod" name="method" required>
                        <option value="">বেছে নিন</option>
                        @foreach ($guides as $key => $g)<option value="{{ $key }}" @if (old('method') === $key) selected @endif>{{ $g['label'] }} ({{ $g['label_en'] }})</option>@endforeach
                    </select><p></p>
                @else
                    <input type="hidden" name="method" value="{{ array_key_first($guides) }}">
                @endif
                <label class="f" for="trx">TrxID</label>
                <input class="in" id="trx" name="trx_id" value="{{ old('trx_id') }}" maxlength="400" autocomplete="off" autocapitalize="characters" placeholder="যেমন 9A7B6C5D4E" required>
                <p class="muted">টাকা পাঠানোর পর যে এসএমএস এসেছে সেখানে আছে। পুরো এসএমএসটি কপি করে দিলেও হবে।</p>
                <label class="f" for="pamount">কত টাকা পাঠিয়েছেন</label>
                <input class="in" id="pamount" name="amount" inputmode="decimal" value="{{ old('amount', $due > 0 ? $due : '') }}" maxlength="12" required><p></p>
                <label class="f" for="psender">যে নম্বর থেকে পাঠিয়েছেন</label>
                <input class="in" id="psender" name="sender" inputmode="tel" value="{{ old('sender', $phone) }}" maxlength="20"><p></p>
                <button class="btn full">জমা দিন</button>
            </form>
            @if ($claims->isNotEmpty())
                <ul class="claims">@foreach ($claims as $cl)<li><b>{{ $cl->trx_id }}</b>, {{ $money($cl->amount) }}<small @if ($cl->status === 'rejected') class="late" style="color:var(--bad)" @endif>{{ $cl->status === 'pending' ? 'অফিস মিলিয়ে দেখছে' : $cl->reason }}</small></li>@endforeach</ul>
            @endif
        </div>
        <p class="muted" style="margin:16px 0 10px">সমস্যা হলে সরাসরি জানান:</p>
        @else
        <p style="margin:16px 0 10px">টাকা পাঠানোর পর ট্রানজেকশন আইডি (TrxID) আমাদের জানান। অফিস মিলিয়ে নিলে এখানে বিল পরিশোধিত দেখাবে।</p>
        @endif
        <div class="two">
            @if ($wa)<a class="btn line" target="_blank" rel="noopener" href="https://wa.me/88{{ $wa }}?text={{ rawurlencode("বিল পরিশোধ করেছি।\nগ্রাহক আইডি: " . $client->username . "\nটাকা: \nTrxID: ") }}">WhatsApp-এ জানান</a>@endif
            @if ($officePhone)<a class="btn line" href="tel:{{ $tel($officePhone) }}">কল করুন</a>@endif
        </div>
        <div class="note">আমরা কখনো আপনার বিকাশ বা নগদের পিন কিংবা ওটিপি চাই না। কেউ চাইলে দেবেন না।</div>
    </section>
    @endif

    <section class="card">
        <h2>বিল</h2>
        @php $bills = $billing['bills']; @endphp
        @forelse ($bills->take(6) as $b)
            @if ($loop->first)<ul class="list">@endif
            @include('portal._bill')
            @if ($loop->last)</ul>@endif
        @empty
            <p class="muted">এখনো কোনো বিল তৈরি হয়নি।</p>
        @endforelse
        @if ($bills->count() > 6)
            <details class="more"><summary>আগের বিল দেখুন</summary><ul class="list">@foreach ($bills->slice(6)->take(30) as $b)@include('portal._bill')@endforeach</ul></details>
        @endif
    </section>

    <section class="card">
        <h2>পেমেন্ট</h2>
        @forelse ($billing['payments']->take(12) as $p)
            @if ($loop->first)<ul class="list">@endif
            <li><span>{{ $day($p->payment_date) }}<small>{{ $methodText[$p->payment_method] ?? $p->method_label }}@if ($p->dueBill) · {{ $month($p->dueBill) }}@endif @if ($p->transaction_id) · {{ $p->transaction_id }}@endif</small></span><b class="r">{{ $money($p->amount) }}</b></li>
            @if ($loop->last)</ul>@endif
        @empty
            <p class="muted">এখনো কোনো পেমেন্ট নেই।</p>
        @endforelse
    </section>

    <section class="card" id="help">
        <h2>সমস্যা জানান</h2>
        @if (session('portal_ok'))<div class="good" role="status">{{ session('portal_ok') }}</div>@endif
        @if ($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
        @if ($toRate)
            <p>টিকেট #{{ $toRate->id }} সমাধান হয়েছে। <a href="{{ route('portal.rate', $toRate->id) }}"><b>কাজ কেমন হয়েছে জানান</b></a></p>
        @endif
        @if ($client->closed_at)
            <p class="muted">এই সংযোগটি বন্ধ আছে। আবার চালু করতে অফিসে কল করুন।</p>
        @elseif ($openTicket)
            <p><b>অভিযোগ #{{ $openTicket->id }}</b> নিয়ে কাজ চলছে। {{ $ticketText($openTicket) }}</p>
            <p class="muted">নতুন কিছু জানাতে অফিসে কল করুন।</p>
        @else
            <form method="POST" action="{{ route('portal.complain') }}" id="complain" data-check="{{ route('portal.check') }}">
                @csrf
                <input type="hidden" name="tried" value="">
                <input type="hidden" name="c" value="{{ $client->id }}">
                <label class="f" for="problem">কী সমস্যা?</label>
                <select class="in" id="problem" name="problem" required>
                    <option value="">বেছে নিন</option>
                    @foreach ($problems as $key => $p)<option value="{{ $key }}" @if (old('problem') === $key) selected @endif>{{ $p[0] }}</option>@endforeach
                </select>
                <p></p>
                <label class="f" for="details">বিস্তারিত (না লিখলেও চলবে)</label>
                <textarea class="in" id="details" name="details" maxlength="1000">{{ old('details') }}</textarea>
                <p></p>
                <button class="btn full">অভিযোগ পাঠান</button>
            </form>
            <div id="first" tabindex="-1" hidden>
                <p id="firstText" style="font-weight:600"></p>
                <ol class="checks" id="firstChecks"></ol>
                <div class="two"><button type="button" class="btn" id="stillBad">ঠিক হয়নি, অভিযোগ পাঠান</button><button type="button" class="btn line" id="nowGood">ঠিক হয়ে গেছে</button></div>
                <button type="button" class="link" id="changeIt">লেখা বদলান</button>
            </div>
            <div class="good" id="allGood" role="status" tabindex="-1" hidden>শুনে ভালো লাগল। কোনো অভিযোগ পাঠানো হয়নি, আবার সমস্যা হলে এখানেই জানাবেন।</div>
        @endif
        @php $old = $tickets->reject(fn ($t) => $openTicket && $t->id === $openTicket->id); @endphp
        @if ($old->isNotEmpty())
            <details class="more"><summary>আগের অভিযোগ</summary><ul class="list">
                @foreach ($old as $t)<li><span>#{{ $t->id }} {{ $t->isNewConnection() ? 'নতুন সংযোগ' : $t->typeName() }}<small>{{ $day($t->opened_at) }}</small></span><small class="r">{{ $ticketText($t) }}</small></li>@endforeach
            </ul></details>
        @endif
        @if ($isp->phone || $officePhone)
            <div class="two" style="margin-top:14px"><a class="btn line" href="tel:{{ $tel($isp->phone ?: $officePhone) }}">সাপোর্টে কল করুন: {{ $isp->phone ?: $officePhone }}</a></div>
        @endif
    </section>
    @if (!$client->closed_at && $openTicket)@include('portal._place')@endif
</main>
@endsection
@section('js')
@if (!$client->closed_at && !$at)
<script src="{{ asset('js/locate.js') }}?v={{ \App\Support\AssetVersion::current() }}"></script>
<script>
(function () {
    var form = document.getElementById('placeForm'), b = form.querySelector('button'), label = b.textContent, box = document.getElementById('placeSay');
    var WHY = { insecure: 'এই ফোনে লোকেশন পাওয়া যাচ্ছে না।', blocked: 'লোকেশন বন্ধ করা আছে। ব্রাউজারের সেটিংস থেকে এই সাইটকে লোকেশনের অনুমতি দিন।', none: 'লোকেশন পাওয়া যায়নি। ফোনের লোকেশন (GPS) চালু করে আবার চাপুন।' };
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (b.disabled) return;
        b.disabled = true; b.textContent = 'লোকেশন খোঁজা হচ্ছে…'; box.hidden = true;
        window.locateMe(function (at) {
            form.elements.lat.value = at.latitude; form.elements.lng.value = at.longitude; form.elements.accuracy.value = at.accuracy;
            form.submit();   // does not come back here
        }, function (why) { b.disabled = false; b.textContent = label; box.textContent = WHY[why]; box.hidden = false; });
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
})();
</script>
@endif
<script>
(function () {
    var form = document.getElementById('complain');
    if (!form) return;
    var el = function (id) { return document.getElementById(id); }, button = form.querySelector('button'), label = button.textContent;
    var send = function () { button.disabled = true; el('stillBad').disabled = true; form.submit(); };   // submit() does not come back here
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (button.disabled) return;
        button.disabled = true; button.textContent = 'একটু অপেক্ষা করুন…';
        var stop = window.AbortController ? new AbortController() : null;
        if (stop) setTimeout(function () { stop.abort(); }, 15000);
        // no answer for whatever reason: the complaint simply goes out
        fetch(form.dataset.check, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: stop ? stop.signal : undefined })
            .then(function (r) { if (!r.ok) throw 0; return r.json(); })
            .then(function (d) {
                if (!d.answer) return send();
                el('firstText').textContent = d.answer.message;
                el('firstChecks').textContent = '';
                d.answer.checks.forEach(function (t) { var li = document.createElement('li'); li.textContent = t; el('firstChecks').appendChild(li); });
                button.disabled = false; button.textContent = label;
                form.hidden = true; el('first').hidden = false; el('first').focus();
            }).catch(send);
    });
    el('stillBad').addEventListener('click', function () { form.elements.tried.value = '1'; send(); });
    el('nowGood').addEventListener('click', function () { el('first').hidden = true; el('allGood').hidden = false; el('allGood').focus(); });
    el('changeIt').addEventListener('click', function () { el('first').hidden = true; form.hidden = false; });
    // back button: the page can come back with its buttons still off
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
})();
document.querySelectorAll('.copy').forEach(function (b) {
    b.addEventListener('click', function () {
        var text = b.dataset.copy, done = function () { b.textContent = 'কপি হয়েছে'; setTimeout(function () { b.textContent = 'কপি'; }, 1600); };
        function old() {
            var t = document.createElement('textarea'); t.value = text; t.style.position = 'fixed'; t.style.opacity = 0;
            document.body.appendChild(t); t.select(); if (document.execCommand('copy')) done(); t.remove();
        }
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, old); else old();
    });
});
</script>
@endsection
