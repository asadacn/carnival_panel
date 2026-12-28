@extends('portal.layout')
@section('title', 'আমার বিল - লগইন')
@section('css')
        .code{letter-spacing:.4em;text-align:center;font-size:26px;font-weight:600}
        .row{display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px 16px;margin-top:8px}
        .row form{margin:0}
@endsection
@section('body')
<header class="top"><div class="top-in">
    <a href="{{ url('/') }}"><img src="{{ optional($isp)->logo_url ?: asset('img/logo.png') }}" alt="{{ optional($isp)->isp_name }}"></a><b>আমার বিল</b>
</div></header>
<main>
    <div class="card">
        @if ($waiting)
            @php $local = substr($waiting, 2); @endphp
            <h1>কোডটি লিখুন</h1>
            <p class="muted"><b>{{ $local }}</b> নম্বরটি আমাদের কাছে নিবন্ধিত থাকলে এসএমএসে ৬ সংখ্যার একটি কোড যাবে।</p>
            @if ($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('portal.verify') }}">
                @csrf
                <label class="f" for="code">কোড</label>
                <input class="in code" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
                <p></p>
                <button class="btn full">লগইন করুন</button>
            </form>
            <div class="row">
                <form method="POST" action="{{ route('portal.code') }}">@csrf<input type="hidden" name="phone" value="{{ $local }}"><button class="link">নতুন কোড পাঠান</button></form>
                <a class="link" href="{{ route('portal.login', ['change' => 1]) }}">নম্বর বদলান</a>
            </div>
            <p class="muted">কোড না এলে হয়তো অন্য নম্বর দিয়ে সংযোগ নেওয়া আছে। অফিসে কল করে জেনে নিন।</p>
        @else
            <h1>নিজের বিল নিজেই দেখুন</h1>
            <p class="muted">ইন্টারনেট সংযোগ নেওয়ার সময় যে মোবাইল নম্বর দিয়েছিলেন সেটি লিখুন। এসএমএসে একটি কোড যাবে।</p>
            @if ($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('portal.code') }}" onsubmit="this.querySelector('button').disabled=true">
                @csrf
                <label class="f" for="phone">মোবাইল নম্বর</label>
                <input class="in" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX" value="{{ old('phone') }}" required autofocus>
                <p></p>
                <button class="btn full">কোড পাঠান</button>
            </form>
        @endif
    </div>
    @if (optional($isp)->billing_phone)
        <p class="muted" style="text-align:center">সাহায্য দরকার? <a href="tel:{{ preg_replace('/[^\d+]/', '', $isp->billing_phone) }}">{{ $isp->billing_phone }}</a></p>
    @endif
</main>
@endsection
