<?php

namespace App\Services\Security;

use App\Models\AccessDetail;
use App\Models\AccessEvent;
use Illuminate\Support\Collection;

/**
 * Tout ce qu'on sait d'une adresse IP sur 12 mois (0.19.0) : résumé et tentatives, la plus récente d'abord. Les refus
 * d'avant la 0.19.0 n'ont pas de détail : ils restent en une ligne par heure, avec leur nombre.
 */
class AccessHistory
{
    /** Tentatives affichées au plus. */
    public const LIMIT = 300;

    public function __construct(private GeoIp $geoIp) {}

    /** @return array{ip: string, country: ?string, place: ?string, network: array{asn: ?int, name: ?string}, hostname: ?string, first: mixed, last: mixed, attempts: int, refused: int, undetailed: int, rows: Collection<int, AccessDetail|AccessEvent>, more: bool} */
    public function for(string $ip): array
    {
        $events = AccessEvent::query()->where('ip', $ip);
        $details = AccessDetail::query()->where('ip', $ip);
        $attempts = (int) (clone $events)->whereIn('type', AccessEvent::ATTEMPTS)->sum('hits');
        $place = $this->geoIp->place($ip);

        $rows = (clone $details)->latest('created_at')->latest('id')->limit(self::LIMIT + 1)->get()->toBase()
            ->concat((clone $events)->whereDoesntHave('details')->latest('created_at')->latest('id')->limit(self::LIMIT + 1)->get())
            ->sortByDesc('created_at')->values();

        return [
            'ip' => $ip,
            'country' => (clone $events)->whereNotNull('country')->latest('id')->value('country'),
            'place' => implode(', ', array_filter([$place['city'], $place['region'] !== $place['city'] ? $place['region'] : null])) ?: null,
            'network' => $this->geoIp->network($ip),
            'hostname' => (clone $details)->whereNotNull('hostname')->latest('id')->value('hostname') ?: null,
            'first' => (clone $events)->oldest('created_at')->first()?->created_at,
            'last' => $rows->max(fn (AccessDetail|AccessEvent $row) => $row->last_seen_at ?? $row->created_at),
            'attempts' => $attempts,
            'refused' => (int) (clone $events)->whereIn('type', AccessEvent::REFUSED)->sum('hits'),
            'undetailed' => max(0, $attempts - (clone $details)->whereIn('type', AccessEvent::ATTEMPTS)->count()),
            'rows' => $rows->take(self::LIMIT),
            'more' => $rows->count() > self::LIMIT,
        ];
    }
}
