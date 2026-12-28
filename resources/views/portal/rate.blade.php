@extends('portal.layout')
@section('title', 'কাজ কেমন হয়েছে')
@section('css')
        .stars{border:0;margin:0 0 6px;padding:0;display:flex;flex-direction:row-reverse;justify-content:center;gap:4px}
        .stars input{position:absolute;opacity:0;width:1px;height:1px}
        .stars label{font-size:46px;line-height:1;padding:6px;color:#CBD2E3;cursor:pointer}
        .stars input:checked ~ label{color:#F2A20C}
        .stars input:focus-visible + label{outline:3px solid #9DB8F5;border-radius:10px}
        @media (hover:hover){.stars label:hover,.stars label:hover ~ label{color:#F2A20C}}
        .word{text-align:center;font-weight:600;min-height:26px;margin-bottom:12px}
        .given{font-size:34px;letter-spacing:4px;color:#F2A20C;margin:0 0 6px}
@endsection
@section('body')
<header class="top"><div class="top-in"><img src="{{ $isp->logo_url }}" alt=""><b>{{ $isp->isp_name }}</b></div></header>
<main>
    <section class="card">
        @if ($row->stars)
            <h1>ধন্যবাদ!</h1>
            <p class="given" role="img" aria-label="৫ এর মধ্যে {{ $row->stars }}">{{ str_repeat('★', $row->stars) }}</p>
            <p>আপনার মতামত অফিসে পৌঁছেছে।</p>
        @elseif (!$open)
            <h1>সময় শেষ</h1>
            <p>টিকেট #{{ $row->ticket_id }} নিয়ে এখন আর মতামত দেওয়া যাবে না। কোনো সমস্যা থাকলে অফিসে কল করুন।</p>
        @else
            <h1>কাজ কেমন হয়েছে?</h1>
            <p class="muted">টিকেট #{{ $row->ticket_id }}@if ($row->technician), টেকনিশিয়ান {{ $row->technician->name }}@endif</p>
            @if ($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('rating.store', $row->token) }}">
                @csrf
                <fieldset class="stars" aria-label="কয়টি তারা">
                    @foreach (array_reverse(\App\Models\TicketRating::WORDS, true) as $n => $word)
                        <input type="radio" name="stars" id="s{{ $n }}" value="{{ $n }}" data-word="{{ $word }}" required @if ((int) old('stars') === $n) checked @endif><label for="s{{ $n }}" title="{{ $word }}"><span aria-hidden="true">★</span><span style="position:absolute;width:1px;height:1px;overflow:hidden">{{ $n }}, {{ $word }}</span></label>
                    @endforeach
                </fieldset>
                <p class="word" id="word" aria-live="polite">তারায় চাপুন</p>
                <label class="f" for="comment">কিছু বলতে চান? (না লিখলেও চলবে)</label>
                <textarea class="in" id="comment" name="comment" maxlength="500">{{ old('comment') }}</textarea>
                <p></p>
                <button class="btn full">পাঠান</button>
            </form>
        @endif
    </section>
</main>
@endsection
@section('js')
<script>
document.querySelectorAll('.stars input').forEach(function (i) {
    var show = function () { document.getElementById('word').textContent = i.dataset.word; };
    i.addEventListener('change', show); if (i.checked) show();
});
</script>
@endsection
