<?php

use App\Http\Middleware\EnsureClaudeAccess;
use App\Mcp\Servers\GapServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// Connecteur Claude (0.5.0), hors du groupe « web » (ni session ni CSRF). Ouvert hors de France
// (RestrictToFrance::OPEN_PATHS) car Claude appelle depuis les serveurs d'Anthropic ; protégé par le jeton OAuth
// (Passport, « auth:api »), le compte autorisé de GAP et une limite de 60 appels par minute.
//
// Découverte OAuth (.well-known/oauth-protected-resource et oauth-authorization-server) et enregistrement automatique
// des clients (POST /oauth/register). /oauth/authorize et /oauth/token sont celles de Passport ; /oauth/authorize,
// ouverte dans le navigateur de Gérald, reste soumise au blocage hors France.
Route::middleware('throttle:oauth-connecteur')->group(fn () => Mcp::oauthRoutes());

Mcp::web('/mcp', GapServer::class)
    ->middleware(['auth:api', EnsureClaudeAccess::class, 'throttle:mcp'])
    ->name('mcp');
