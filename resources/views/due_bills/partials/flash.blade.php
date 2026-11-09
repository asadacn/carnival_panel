{{-- Shows ->with('success' | 'error' | 'info', ...) messages as a toast.
     The layout only renders laracasts/flash messages, so these were never shown on the billing pages. --}}
@php
    $dbFlash = collect(['success', 'error', 'info'])
        ->filter(function ($k) { return session()->has($k) && is_string(session($k)); })
        ->map(function ($k) { return ['type' => $k, 'text' => session($k)]; })
        ->values();
@endphp
@if($dbFlash->isNotEmpty())
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var items = @json($dbFlash);
        if (typeof Swal === 'undefined') { return; }
        items.forEach(function (m, i) {
            setTimeout(function () {
                Swal.fire({
                    toast: true, position: 'top-end', showConfirmButton: false,
                    timer: m.type === 'error' ? 7000 : 4500, timerProgressBar: true,
                    icon: m.type === 'error' ? 'error' : (m.type === 'info' ? 'info' : 'success'),
                    text: m.text
                });
            }, i * 600);
        });
    });
</script>
@endif
