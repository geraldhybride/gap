<?php

namespace App\Http\Middleware;

use App\Models\AccessEvent;
use App\Models\AppSetting;
use App\Services\Security\GeoIp;
use App\Services\Security\TemporaryAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocage hors France (middleware global) : une requête dont l'adresse n'est pas située dans un pays de
 * config('gap.country_filter.countries') est refusée (page 403), d'après la base DB-IP Lite (App\Services\Security\GeoIp).
 *
 * Passent toujours :
 * - les chemins de OPEN_PATHS, appelés par des machines hors de France et protégés autrement (jeton, signature) ;
 * - les adresses privées ou locales (poste de développement) ;
 * - une adresse ouverte par le lien de secours (App\Services\Security\TemporaryAccess, 10 minutes).
 *
 * Base des pays absente (avant le premier geoip:update) : rien n'est bloqué, l'écran Sécurité le signale.
 * Secours en SSH : php artisan gap:filtre off.
 */
class RestrictToFrance
{
    /**
     * Chemins toujours ouverts. Contrôle de santé (up), lien de secours, et pour les étapes suivantes : connecteur
     * Claude (mcp, découverte et jetons OAuth, serveurs d'Anthropic aux États-Unis), webhooks (WhatsApp de Meta,
     * notifications de Google Agenda). oauth/authorize, ouverte dans le navigateur, reste filtrée.
     */
    public const OPEN_PATHS = ['up', 'acces-secours/*', 'webhooks/*', 'mcp',
        '.well-known/oauth-protected-resource*', '.well-known/oauth-authorization-server*', 'oauth/register', 'oauth/token'];

    /** Réglage du secours « gap:filtre on|off » (vrai par défaut). */
    public const SETTING = 'security.country_filter';

    public function __construct(private GeoIp $geoIp) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->allows($request)) {
            return $next($request);
        }

        $country = $this->geoIp->country($request->ip());
        AccessEvent::countryRefused($request, $country);

        return response()->view('errors.country-refused', [
            'ip' => $request->ip(),
            'country' => GeoIp::name($country),
        ], 403)->header('X-Robots-Tag', 'noindex');
    }

    private function allows(Request $request): bool
    {
        $ip = $request->ip();

        if (! self::enabled() || $request->is(...self::OPEN_PATHS) || GeoIp::isPrivate($ip) || ! $this->geoIp->available()) {
            return true;
        }

        return in_array($this->geoIp->country($ip), self::countries(), true) || TemporaryAccess::active($ip);
    }

    public static function enabled(): bool
    {
        return (bool) config('gap.country_filter.enabled', true) && (bool) AppSetting::get(self::SETTING, true);
    }

    /** @return list<string> */
    public static function countries(): array
    {
        return array_values((array) config('gap.country_filter.countries', ['FR']));
    }
}
