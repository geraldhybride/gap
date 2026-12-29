<?php

namespace App\Models;

use App\Services\Security\GeoIp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Détail d'une tentative d'accès (0.19.0) : une ligne par tentative, gardée 12 mois (model:prune), alors que AccessEvent
 * regroupe les refus par adresse et par heure. Écrit par AccessEvent, lu par App\Services\Security\AccessHistory.
 *
 * Tout ce que le visiteur envoie est limité en longueur. Jamais gardés : cookies, en-tête Authorization, contenu des
 * formulaires (noms des champs seulement), valeurs des paramètres secrets (SECRET), jeton du lien de secours.
 */
class AccessDetail extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Lignes gardées par adresse et par jour : au-delà (robot insistant), seul le compteur continue. */
    public const DAILY_LIMIT = 500;

    /** Paramètres dont la valeur n'est jamais gardée. */
    private const SECRET = '/code|state|token|secret|pass|pwd|key|auth|session|sig|credential|jeton|cookie/i';

    /** En-têtes gardés tels quels (les autres sont ignorés). */
    private const HEADERS = ['accept', 'accept-encoding', 'content-type', 'content-length', 'origin', 'x-requested-with',
        'x-forwarded-for', 'x-real-ip', 'via', 'forwarded', 'from', 'dnt', 'sec-gpc', 'sec-ch-ua', 'sec-ch-ua-platform',
        'sec-ch-ua-mobile', 'sec-fetch-site', 'sec-fetch-mode', 'sec-fetch-dest', 'purpose'];

    protected $fillable = ['access_event_id', 'type', 'ip', 'country', 'region', 'city', 'asn', 'operator', 'hostname', 'email',
        'method', 'host', 'path', 'query', 'referer', 'user_agent', 'language', 'technical', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'technical' => 'array', 'asn' => 'integer'];
    }

    public static function capture(AccessEvent $event, Request $request, string $path): void
    {
        $ip = $event->ip;
        if (static::query()->where('ip', $ip)->where('created_at', '>=', now()->startOfDay())->count() >= self::DAILY_LIMIT) {
            return;
        }

        $geoIp = app(GeoIp::class);
        $place = $geoIp->place($ip);
        $network = $geoIp->network($ip);
        $text = fn (?string $value, int $limit) => filled($value) ? Str::limit(mb_scrub($value), $limit, '') : null;

        static::query()->create([
            'access_event_id' => $event->id,
            'type' => $event->type,
            'ip' => $ip,
            'country' => $event->country,
            'region' => $text($place['region'], 120),
            'city' => $text($place['city'], 120),
            'asn' => $network['asn'],
            'operator' => $text($network['name'], 250),
            'email' => $event->email,
            'method' => $text($request->getMethod(), 10),
            'host' => $text($request->headers->get('host'), 250),
            'path' => $text($path, 500),
            'query' => $text(self::safeQuery($request->query->all()), 2000),
            'referer' => $text(self::safeReferer($request->headers->get('referer')), 500),
            'user_agent' => $text($request->userAgent(), 500),
            'language' => $text($request->headers->get('accept-language'), 120),
            'technical' => array_filter([
                'protocol' => $text($request->server('SERVER_PROTOCOL'), 20),
                'scheme' => $request->getScheme(),
                'port' => $text((string) $request->server('REMOTE_PORT'), 10),
                'fields' => array_map(fn ($name) => $text((string) $name, 60), array_slice(array_keys($request->request->all()), 0, 30)),
                'headers' => array_filter(array_map(fn (string $name) => $text($request->headers->get($name), 300), array_combine(self::HEADERS, self::HEADERS))),
            ]),
            'created_at' => now(),
        ]);
    }

    /** « page=2&code=•••» : valeurs secrètes masquées, valeurs longues coupées. */
    private static function safeQuery(array $query): ?string
    {
        $parts = [];
        foreach (array_slice($query, 0, 40, true) as $name => $value) {
            $value = is_array($value) ? '[…]' : Str::limit((string) $value, 200);
            $parts[] = Str::limit((string) $name, 80).'='.(preg_match(self::SECRET, (string) $name) ? '•••' : $value);
        }

        return $parts ? implode('&', $parts) : null;
    }

    /** Page d'origine, sans ses paramètres ni le jeton d'un lien de secours. */
    private static function safeReferer(?string $referer): ?string
    {
        return $referer === null ? null : preg_replace('#(/acces-secours/).*#', '$1•••', strtok($referer, '?#') ?: '');
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(AccessEvent::RETENTION_MONTHS));
    }
}
