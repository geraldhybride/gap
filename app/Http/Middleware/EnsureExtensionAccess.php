<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API de l'extension Chrome (0.8.0), après « auth:api » : jeton délivré au client OAuth de l'extension
 * (config('gap.extension.client_id')), de portée « chrono », pour le compte qui ouvre GAP (pas les adresses du seul
 * connecteur Claude). Note le dernier appel (AppSetting « extension.last_call »), lu par Réglages › Connexions.
 */
class EnsureExtensionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if (! $user instanceof User || ! $user->isAllowed()) {
            return response()->json(['message' => 'Compte non autorisé dans GAP.'], 403);
        }
        if ($token === null || ! $token->can(config('gap.extension.scope')) || (string) $token->oauth_client_id !== config('gap.extension.client_id')) {
            return response()->json(['message' => 'Jeton non prévu pour l\'extension Chrome.'], 403);
        }

        $last = AppSetting::get('extension.last_call');
        if (! $last || CarbonImmutable::parse($last)->lt(now()->subMinutes(5))) {
            AppSetting::put('extension.last_call', now()->toIso8601String()); // au plus toutes les 5 minutes
        }

        return $next($request);
    }
}
