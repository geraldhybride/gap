{{-- Application installable (0.7.0) : manifeste, couleur de la barre du téléphone, réglages iPhone, service worker. --}}
{{-- Adresse du manifeste FIXE (pas de ?v=) : Android retrouve ainsi l'application installée et la met à jour (couleurs, icônes). --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="theme-color" content="#a21968">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="GAP">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<script src="{{ asset('js/gap/pwa.js') }}?v={{ @filemtime(public_path('js/gap/pwa.js')) }}" defer></script>
