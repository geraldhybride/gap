<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Accès ouvert pour {{ $minutes }} minutes</title>
</head>
<body style="margin:0; min-height:100vh; display:grid; place-items:center; background:#e9e8e3; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <main style="max-width:28rem; padding:2rem; background:#fff; border-radius:1.5rem; box-shadow:0 1px 3px rgba(0,0,0,.08); text-align:center;">
        <img src="{{ asset('images/logo-hybride-conseil.png') }}" alt="Hybride Conseil" style="height:48px;">
        <h1 style="font-size:1.25rem; margin:1.25rem 0 .5rem;">Accès ouvert pour {{ $minutes }} minutes</h1>
        <p style="color:#6b7280; line-height:1.5; margin:0 0 1.25rem;">
            Votre adresse ({{ $ip }}) peut ouvrir GAP jusqu'à {{ $until }}. La connexion par Google reste obligatoire.
        </p>
        <a href="{{ url('/') }}" style="display:inline-block; padding:.7rem 1.2rem; border-radius:.6rem; background:#436bd7; color:#fff; text-decoration:none; font-weight:bold;">Ouvrir GAP</a>
    </main>
</body>
</html>
