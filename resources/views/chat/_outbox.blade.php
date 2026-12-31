{{-- Messages waiting for the internet: on every panel page, so they leave as soon as one is open and online --}}
@if (auth()->check() && Gate::allows('chat.use') && \App\Services\TeamChat::ready())
<script src="{{ asset('js/chat-outbox.js') }}?v={{ \App\Support\AssetVersion::current() }}" data-user="{{ auth()->id() }}" data-url="{{ url('chat') }}"></script>
@endif
