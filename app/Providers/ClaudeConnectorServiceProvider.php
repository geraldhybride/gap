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
 * Google habituelle. Jeton d'accès d'une heure, renouvelable 30 jours.
 */
class ClaudeConnectorServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Passport::authorizationView('mcp.authorize');
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'Lire et écrire dans GAP depuis Claude']);

        // Les appels de Claude arrivent d'adresses différentes à chaque requête : limite par compte.
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by('mcp:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
