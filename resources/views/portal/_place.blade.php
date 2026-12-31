{{-- "Give my home's location": once, from the client's own phone. Changing it later is for the office. --}}
<section class="card" id="place">
    <h2>বাসার লোকেশন</h2>
    @if ($at)
        @if (session('portal_place'))<div class="good" role="status">ধন্যবাদ, আপনার বাসার লোকেশন পেয়েছি।</div>@endif
        <p class="muted">আপনার বাসার লোকেশন আমাদের কাছে আছে, টেকনিশিয়ান সহজে পৌঁছাতে পারবে। ভুল হলে বা বাসা বদলালে অফিসে কল করুন।</p>
        <a target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ $at[0] }},{{ $at[1] }}">ম্যাপে দেখুন</a>
    @else
        <p>লোকেশন দিলে লাইনে সমস্যা হলে টেকনিশিয়ান দ্রুত আপনার বাসা খুঁজে পাবে। বাসায় থাকলে তবেই চাপুন।</p>
        <div class="err" id="placeSay" role="alert" @if (!$errors->place->any()) hidden @endif>{{ $errors->place->first() }}</div>
        <form method="POST" action="{{ route('portal.location') }}" id="placeForm">
            @csrf
            <input type="hidden" name="c" value="{{ $client->id }}">
            <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
            <button class="btn line full">আমি বাসায় আছি, লোকেশন দিন</button>
        </form>
    @endif
</section>
