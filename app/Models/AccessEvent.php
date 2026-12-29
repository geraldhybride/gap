<?php

namespace App\Models;

use App\Services\Security\GeoIp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Historique des accès (0.10.0, Réglages › Historique des accès) : connexions à GAP, connexions refusées, accès
 * refusés hors de France (une ligne par adresse et par heure, « hits » = nombre de tentatives), lien de secours créé
 * ou utilisé, déconnexions. Le détail de chaque tentative est dans AccessDetail (0.19.0). Gardé 12 mois (model:prune). Jamais bloquant : une erreur d'écriture est ignorée.
 */
class AccessEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Durée de conservation, en mois (choix de Gérald : 1 an). */
    public const RETENTION_MONTHS = 12;

    /** Types : clé => [libellé, couleur Filament]. */
    public const TYPES = [
        'login' => ['Connexion', 'success'],
        'connector_login' => ['Connexion pour le connecteur Claude', 'info'],
        'logout' => ['Déconnexion', 'gray'],
        'login_refused' => ['Connexion refusée', 'danger'],
        'country_refused' => ['Accès refusé hors de France', 'warning'],
        'bypass_created' => ['Lien de secours créé', 'info'],
        'bypass_used' => ['Lien de secours utilisé', 'warning'],
    ];

    /** Tentatives de connexion placées sur la carte du monde (0.18.0) : ni les déconnexions, ni la création du lien. */
    public const ATTEMPTS = ['login', 'connector_login', 'login_refused', 'country_refused', 'bypass_used'];

    /** Parmi elles, celles qui ont été refusées. */
    public const REFUSED = ['login_refused', 'country_refused'];

    protected $fillable = ['type', 'ip', 'country', 'email', 'path', 'user_agent', 'hits', 'created_at', 'last_seen_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime', 'hits' => 'integer'];
    }

    public static function record(string $type, ?Request $request = null, array $extra = []): void
    {
        $request ??= request();

        try {
            $ip = $request->ip();
            $event = static::query()->create([
                'type' => $type,
                'ip' => $ip,
                'country' => self::countryOf($ip),
                'path' => Str::limit('/'.ltrim($request->path(), '/'), 250, ''),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'created_at' => now(),
                ...$extra,
            ]);
            self::detail($event, $request, $extra['path'] ?? null);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Accès refusé hors de France : regroupé par adresse et par heure. */
    public static function countryRefused(Request $request, ?string $country): void
    {
        try {
            $ip = $request->ip();
            $event = static::query()->where('ip', $ip)->where('type', 'country_refused')
                ->where('created_at', '>=', now()->startOfHour())->latest('id')->first();

            if (! $event) {
                static::record('country_refused', $request, ['country' => $country, 'last_seen_at' => now()]);

                return;
            }

            $event->increment('hits', 1, ['last_seen_at' => now()]);
            self::detail($event, $request);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Détail de la tentative : une erreur ici n'efface pas l'événement déjà noté. */
    private static function detail(self $event, Request $request, ?string $path = null): void
    {
        try {
            AccessDetail::capture($event, $request, $path ?? '/'.ltrim($request->path(), '/'));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return HasMany<AccessDetail, $this> */
    public function details(): HasMany
    {
        return $this->hasMany(AccessDetail::class);
    }

    private static function countryOf(?string $ip): ?string
    {
        if (! $ip || GeoIp::isPrivate($ip)) {
            return null;
        }

        try {
            return app(GeoIp::class)->country($ip);
        } catch (Throwable) {
            return null;
        }
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
