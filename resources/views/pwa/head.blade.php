{{-- Makes the panel installable. Include in the <head> of every full page layout. --}}
<link rel="manifest" href="{{ asset('manifest.json') }}">
<meta name="theme-color" content="#13224F">
<link rel="apple-touch-icon" href="{{ asset('pwa/apple-touch-icon.png') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Carnival">
<style>[data-pwa-install][hidden]{display:none!important}</style>
<script src="{{ asset('pwa/pwa.js') }}?v={{ \App\Support\AssetVersion::current() }}" data-lang="{{ app()->getLocale() }}" defer></script>
