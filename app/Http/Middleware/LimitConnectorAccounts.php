<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adresses réservées au connecteur Claude (config('gap.connector_emails'), 0.7.10) : leur session ne sert qu'à la page
 * d'autorisation OAuth et se ferme dès la réponse (autoriser ou refuser). Partout ailleurs, la session d'un compte qui
 * n'ouvre pas GAP est fermée et renvoyée à la page de connexion. Posé sur le groupe « web » et sur le panneau Filament.
 */
class LimitConnectorAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User || $user->isAllowed()) {
            return $next($request);
        }

        if ($user->canUseConnector() && $request->routeIs('passport.authorizations.*')) {
            $response = $next($request);
            if (! $request->isMethod('GET')) {
                $this->close($request);
            }

            return $response;
        }

        $this->close($request);

        return $request->routeIs('auth.google.*', 'filament.app.auth.login')
            ? $next($request)
            : redirect()->to(Filament::getPanel('app')->getLoginUrl());
    }

    private function close(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
