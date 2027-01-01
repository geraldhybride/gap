<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;

/**
 * Connecteur Claude (0.5.0), sur le modèle de Hybride Manager : GAP est son propre serveur d'autorisation OAuth
 * (Laravel Passport) pour le serveur MCP (routes/mcp.php). Consentement : vue « mcp.authorize », après la connexion
 * Google habituelle. Jeton d'accès d'une heure, renouvelable 30 jours. Sert aussi l'extension Chrome des chronos
 * (0.8.0) : portée « chrono », client OAuth fixe (config('gap.extension')), API de routes/api.php.
 */
class ClaudeConnectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Connexion « par appareil » de Passport : inutilisée (ni table, ni client). Avant l'enregistrement des routes.
        Passport::$deviceCodeGrantEnabled = false;
    }

    public function boot(): void
    {
        Passport::authorizationView('mcp.authorize');
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::tokensCan([
            Registrar::OAUTH_SCOPE => 'Lire et écrire dans GAP depuis Claude',
            config('gap.extension.scope') => 'Chronos de GAP depuis l\'extension Chrome',
        ]);

        // Découverte et enregistrement automatique, ouverts à tous : chaque enregistrement crée un client OAuth, d'où une
        // limite par jour (par adresse d'abord : une seule adresse ne peut pas épuiser la limite commune). 0.21.1.
        RateLimiter::for('oauth-connecteur', fn (Request $request) => [
            Limit::perMinute(30)->by('oauth:'.$request->ip()),
            ...($request->is('oauth/register') ? [
                Limit::perDay(10)->by('oauth-client:'.$request->ip()),
                Limit::perDay(100)->by('oauth-client'),
            ] : []),
        ]);

        // Les appels de Claude arrivent d'adresses différentes à chaque requête : limite par compte.
        RateLimiter::for('extension', fn (Request $request) => Limit::perMinute(120)->by('extension:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by('mcp:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
