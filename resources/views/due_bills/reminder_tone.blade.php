@extends('layouts.app')

@section('title', 'Reminder SMS tone')

@section('content')
@php
    $icons = ['first' => 'fa-smile', 'second' => 'fa-meh', 'long' => 'fa-exclamation-circle'];
    $colors = ['first' => '#16A36A', 'second' => '#E07B0B', 'long' => '#E0483F'];
@endphp
<div class="rt-page">

    <x-cv-hero title="Reminder SMS tone" bn="রিমাইন্ডার এসএমএসের ভাষা" icon="fa-comment-dots"
        subtitle="One extra line in the due-bill reminder SMS, chosen by how many bills the client owes. Leave a box empty to send the SMS as before.">
        <a href="{{ route('due-bills.index') }}" class="cv-hbtn"><i class="fas fa-file-invoice-dollar"></i> Due bills</a>
    </x-cv-hero>

    @if (session('tone_ok'))
        <div class="rt-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('tone_ok') }}</div>
    @endif
    @if ($errors->any())
        <div class="rt-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}</div>
    @endif

    <div class="rt-grid">
        <form method="POST" action="{{ route('reminder-tone.update') }}" class="rt-card" id="rtForm">
            @csrf
            @if ($aiEnabled)
                <div class="rt-ai">
                    <div>
                        <b><i class="fas fa-magic"></i> Let AI write all three</b>
                        <small>Nothing is saved until you press Save. Optional wish, e.g. "bKash e pay kora shohoj bolo".</small>
                    </div>
                    <div class="rt-ai-row">
                        <input type="text" id="rtHint" maxlength="300" placeholder="Optional wish for the AI…">
                        <button type="button" class="rt-ai-btn" id="rtAi" data-url="{{ route('reminder-tone.generate') }}"><i class="fas fa-magic"></i> Write with AI</button>
                    </div>
                    <small class="rt-ai-msg" id="rtAiMsg" role="status"></small>
                </div>
            @endif

            @foreach ($segments as $key => $seg)
                <label class="rt-seg" style="--c:{{ $colors[$key] }}">
                    <span class="rt-seg-h">
                        <span class="rt-seg-ic"><i class="fas {{ $icons[$key] }}"></i></span>
                        <span><b>{{ $seg['label'] }}</b><small>{{ $seg['who'] }}</small></span>
                        <em class="rt-count" data-for="{{ $key }}">0/{{ $maxLength }}</em>
                    </span>
                    <textarea name="lines[{{ $key }}]" rows="2" maxlength="{{ $maxLength }}" data-seg="{{ $key }}"
                              placeholder="Empty = no extra line for these clients">{{ old('lines.' . $key, $lines[$key]) }}</textarea>
                </label>
            @endforeach

            <div class="rt-actions">
                <button type="submit" class="rt-btn is-primary"><i class="fas fa-check"></i> Save</button>
            </div>
        </form>

        <aside class="rt-card rt-preview">
            <div class="rt-prev-h">
                <b><i class="fas fa-mobile-alt"></i> How the SMS looks</b>
                <div class="rt-prev-tabs" role="tablist">
                    @foreach ($segments as $key => $seg)
                        <button type="button" data-prev="{{ $key }}" class="{{ $loop->first ? 'is-on' : '' }}">{{ $seg['label'] }}</button>
                    @endforeach
                </div>
            </div>
            <div class="rt-phone">
                <div class="rt-bubble" id="rtBubble"></div>
            </div>
            <small class="rt-muted">Sample client and amounts. The real SMS uses the client's own name, ID and dues.</small>
        </aside>
    </div>
</div>

<style>
    .rt-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#6B7591;--line:#E6E9F2;--soft:#F5F7FC;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .rt-flash{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:14px;margin-bottom:14px;font-weight:600;background:#E8F8F0;color:#0E7A4D;border:1px solid #BFEBD5}
    .rt-flash.is-bad{background:#FFF4E5;color:#9A5300;border-color:#FFD9A8}
    .rt-grid{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:16px;align-items:start}
    .rt-card{background:#fff;border:1px solid var(--line);border-radius:20px;padding:18px;box-shadow:0 14px 34px -28px rgba(19,34,79,.55);display:grid;gap:14px}
    .rt-ai{display:grid;gap:10px;padding:14px;border-radius:16px;background:linear-gradient(90deg,rgba(122,77,224,.07),rgba(229,38,123,.07));border:1px solid rgba(122,77,224,.2)}
    .rt-ai b{display:block;font-size:14.5px}.rt-ai b i{color:#7A4DE0}
    .rt-ai small{color:var(--muted);font-size:12.5px}
    .rt-ai-row{display:flex;gap:8px;flex-wrap:wrap}
    .rt-ai-row input{flex:1 1 220px;height:42px;border:1px solid var(--line);border-radius:12px;padding:0 14px;font-size:14px;background:#fff;outline:none}
    .rt-ai-row input:focus{border-color:#7A4DE0;box-shadow:0 0 0 4px rgba(122,77,224,.12)}
    .rt-ai-btn{height:42px;border:0;border-radius:12px;padding:0 16px;font-weight:700;color:#fff;background:linear-gradient(90deg,#7A4DE0,#E5267B);box-shadow:0 10px 20px -12px rgba(229,38,123,.9);display:inline-flex;gap:8px;align-items:center}
    .rt-ai-btn[disabled]{opacity:.7}
    .rt-ai-msg{font-weight:600}.rt-ai-msg.is-ok{color:#0E7A4D}.rt-ai-msg.is-bad{color:#C9362D}
    .rt-seg{display:grid;gap:8px;margin:0}
    .rt-seg-h{display:flex;gap:10px;align-items:center}
    .rt-seg-h > span:nth-child(2){flex:1;display:grid}
    .rt-seg-h small{color:var(--muted);font-size:12px;font-weight:500}
    .rt-seg-ic{width:36px;height:36px;border-radius:11px;display:grid;place-items:center;background:color-mix(in srgb,var(--c) 12%,#fff);color:var(--c)}
    .rt-count{font-style:normal;font-size:11.5px;color:var(--muted);font-weight:700}
    .rt-seg textarea{border:1px solid var(--line);border-left:4px solid var(--c);border-radius:12px;padding:10px 12px;font-size:15px;font-family:"Hind Siliguri",sans-serif;background:var(--soft);outline:none;resize:vertical;transition:border-color .2s,box-shadow .2s,background .2s}
    .rt-seg textarea:focus{background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.1)}
    .rt-seg textarea.is-new{animation:rtFlash 1.2s ease}
    .rt-actions{display:flex;justify-content:flex-end}
    .rt-btn{height:44px;padding:0 22px;border-radius:12px;border:0;font-weight:700;display:inline-flex;gap:8px;align-items:center}
    .rt-btn.is-primary{background:var(--brand);color:#fff;box-shadow:0 12px 24px -14px rgba(229,38,123,.95)}
    .rt-prev-h{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center}
    .rt-prev-tabs{display:inline-flex;background:var(--soft);border:1px solid var(--line);border-radius:11px;padding:3px;gap:2px}
    .rt-prev-tabs button{border:0;background:transparent;border-radius:8px;padding:5px 10px;font-size:12px;font-weight:700;color:var(--muted)}
    .rt-prev-tabs button.is-on{background:#fff;color:var(--navy);box-shadow:0 4px 12px -6px rgba(19,34,79,.45)}
    .rt-phone{background:#EEF1F8;border-radius:22px;padding:18px;min-height:220px}
    .rt-bubble{background:#fff;border-radius:16px 16px 16px 4px;padding:12px 14px;font-family:"Hind Siliguri",sans-serif;font-size:14.5px;line-height:1.55;white-space:pre-line;box-shadow:0 8px 18px -14px rgba(19,34,79,.6)}
    .rt-bubble mark{background:rgba(229,38,123,.12);color:inherit;border-radius:4px;padding:0 2px}
    .rt-muted{color:var(--muted);font-size:12px}
    @keyframes rtFlash{0%{box-shadow:0 0 0 4px rgba(122,77,224,.35)}100%{box-shadow:none}}
    @media (max-width:991px){.rt-grid{grid-template-columns:minmax(0,1fr)}}
</style>
@endsection

@push('scripts')
<script>
(function () {
    var max = {{ (int) $maxLength }};
    var ispName = {!! json_encode($ispName, JSON_UNESCAPED_UNICODE) !!};
    var samples = {
        first:  { due: '৳1,000.00', prev: null },
        second: { due: '৳1,000.00', prev: ['৳1,000.00', '৳2,000.00'] },
        long:   { due: '৳1,000.00', prev: ['৳2,000.00', '৳3,000.00'] }
    };
    var current = 'first';

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function render() {
        var box = document.querySelector('textarea[data-seg="' + current + '"]');
        var line = box ? box.value.trim() : '';
        var s = samples[current];
        var html = 'প্রিয় রহিম উদ্দিন,\n'
            + (line ? '<mark>' + esc(line) + '</mark>\n' : '')
            + 'গ্রাহক আইডি: rahim01\nনভেম্বর ২০২৬ মাসের বকেয়া: ' + s.due + '\n'
            + (s.prev ? 'পূর্বের বকেয়া: ' + s.prev[0] + '\nসর্বমোট বকেয়া: ' + s.prev[1] + '\n' : '')
            + 'বিকাশ/নগদে পরিশোধ করুন।\n- ' + esc(ispName);
        document.getElementById('rtBubble').innerHTML = html;
    }

    function count(t) {
        var c = document.querySelector('.rt-count[data-for="' + t.dataset.seg + '"]');
        if (c) { c.textContent = t.value.length + '/' + max; }
    }

    document.querySelectorAll('textarea[data-seg]').forEach(function (t) {
        count(t);
        t.addEventListener('input', function () { count(t); if (t.dataset.seg === current) { render(); } });
        t.addEventListener('focus', function () { select(t.dataset.seg); });
    });

    function select(seg) {
        current = seg;
        document.querySelectorAll('[data-prev]').forEach(function (b) { b.classList.toggle('is-on', b.dataset.prev === seg); });
        render();
    }
    document.querySelectorAll('[data-prev]').forEach(function (b) { b.addEventListener('click', function () { select(b.dataset.prev); }); });
    render();

    var ai = document.getElementById('rtAi');
    if (!ai) { return; }
    ai.addEventListener('click', function () {
        var msg = document.getElementById('rtAiMsg');
        var label = ai.innerHTML;
        ai.disabled = true;
        ai.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Writing…';
        msg.className = 'rt-ai-msg';
        msg.textContent = '';
        fetch(ai.dataset.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('#rtForm input[name=_token]').value },
            body: JSON.stringify({ hint: document.getElementById('rtHint').value })
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok || !res.j.ok) { throw new Error(res.j.message || 'failed'); }
            Object.keys(res.j.lines).forEach(function (seg) {
                var t = document.querySelector('textarea[data-seg="' + seg + '"]');
                if (t && res.j.lines[seg]) { t.value = res.j.lines[seg]; count(t); t.classList.remove('is-new'); void t.offsetWidth; t.classList.add('is-new'); }
            });
            render();
            msg.className = 'rt-ai-msg is-ok';
            msg.textContent = 'Written. Read them, change anything you like, then press Save.';
        }).catch(function (e) {
            msg.className = 'rt-ai-msg is-bad';
            msg.textContent = e.message && e.message !== 'failed' ? e.message : 'AI could not write them right now.';
        }).finally(function () {
            ai.disabled = false;
            ai.innerHTML = label;
        });
    });
})();
</script>
@endpush
