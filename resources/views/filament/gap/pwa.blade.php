{{-- Application installable (0.7.0) : manifeste, couleur de la barre du téléphone, réglages iPhone, service worker. --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}?v={{ @filemtime(public_path('manifest.webmanifest')) }}">
<meta name="theme-color" content="#f2542d">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="GAP">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<script src="{{ asset('js/gap/pwa.js') }}?v={{ @filemtime(public_path('js/gap/pwa.js')) }}" defer></script>
