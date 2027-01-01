{{-- Consentement OAuth (Laravel Passport, App\Providers\ClaudeConnectorServiceProvider) : connecteur Claude (0.5.0)
     ou extension Chrome des chronos (0.8.0, réservée au compte qui ouvre GAP). --}}
@php
    $extension = (string) $client->getKey() === config('gap.extension.client_id');
    $allowed = $extension ? $user->isAllowed() : $user->canUseConnector();
    $what = $extension ? 'l\'extension Chrome' : 'Claude';
    // Le nom est choisi par le demandeur : l'adresse de retour et la date, elles, ne trompent pas (0.21.1).
    $returnTo = parse_url((string) ($request->redirect_uri ?: ($client->redirect_uris[0] ?? '')), PHP_URL_HOST);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Connecter {{ $what }} à GAP</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
</head>
<body style="margin:0; min-height:100vh; display:grid; place-items:center; background:#e9e8e3; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <main style="max-width:30rem; margin:1rem; padding:2rem; background:#fff; border-radius:1.25rem; text-align:center;">
        <img src="{{ asset('favicon.svg') }}" alt="" style="height:44px;">
        @if ($allowed)
            <h1 style="font-size:1.25rem; margin:1.25rem 0 .5rem;">Connecter {{ $what }} à GAP ?</h1>
            <p style="color:#6b7280; line-height:1.5; margin:0 0 1rem;">
                <strong style="color:#1f2937;">{{ $client->name }}</strong> demande à utiliser GAP en votre nom
                (<strong style="color:#1f2937;">{{ $user->email }}</strong>).
                <br><a href="{{ request()->fullUrlWithQuery(['prompt' => 'login']) }}" style="color:#a21968;">Utiliser une autre adresse</a>
            </p>
            <p style="font-size:.9rem; line-height:1.5; margin:0 0 1rem; padding:.75rem; background:#f3f4f6; border-radius:.75rem;">
                Retour vers <strong>{{ $returnTo ?: 'adresse inconnue' }}</strong>, connexion enregistrée le
                {{ $client->created_at?->timezone(config('app.timezone'))->format('d/m/Y à H:i') }}.
                <br>Si vous n'avez pas lancé cette connexion vous-même, refusez.
            </p>
            <ul style="text-align:left; color:#4b5563; line-height:1.5; margin:0 0 1.25rem; padding-left:1.25rem;">
                @if ($extension)
                    <li>Lecture : tâches ouvertes, clients, chronos ouverts.</li>
                    <li>Écriture : démarrer, mettre en pause, reprendre et arrêter des chronos.</li>
                    <li>Rien d'autre : ni les tâches, ni les notes, ni l'agenda.</li>
                    <li>La connexion se coupe dans Réglages › Connexions.</li>
                @else
                    <li>Lecture : tâches, clients, temps passé, agenda.</li>
                    <li>Écriture : créer ou modifier une tâche, saisir du temps, déposer le compte rendu d'un agent.</li>
                    <li>Chaque écriture est notée dans le journal de GAP, avec l'agent qui l'a faite.</li>
                    <li>La connexion se coupe dans Réglages › Connexions.</li>
                @endif
            </ul>
            <div style="display:flex; gap:.75rem; justify-content:center;">
                <form method="post" action="{{ route('passport.authorizations.deny') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" style="font-size:1rem; padding:.7rem 1.25rem; border:1px solid #d1d5db; border-radius:.75rem; background:#fff; color:#374151; cursor:pointer;">
                        Refuser
                    </button>
                </form>
                <form method="post" action="{{ route('passport.authorizations.approve') }}">
                    @csrf
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" style="font-size:1rem; padding:.7rem 1.5rem; border:0; border-radius:.75rem; background:#a21968; color:#fff; cursor:pointer;">
                        Autoriser
                    </button>
                </form>
            </div>
        @else
            <h1 style="font-size:1.25rem; margin:1.25rem 0 .5rem;">Compte non autorisé</h1>
            <p style="color:#6b7280; line-height:1.5; margin:0 0 1.25rem;">Cette adresse ne peut pas relier {{ $what }} à GAP.</p>
            <form method="post" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" style="font-size:1rem; padding:.7rem 1.25rem; border:1px solid #d1d5db; border-radius:.75rem; background:#fff; color:#374151; cursor:pointer;">
                    {{ $extension ? 'Fermer' : 'Revenir à Claude' }}
                </button>
            </form>
        @endif
    </main>
</body>
</html>
