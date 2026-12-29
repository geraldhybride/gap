<?php

namespace App\Services\Security;

use Locale;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Pays d'une adresse IP, lu dans la base gratuite « DB-IP Lite » (pays, licence CC BY 4.0 : mention
 * « IP Geolocation by DB-IP » là où le pays est affiché), téléchargée chaque mois par geoip:update dans
 * storage/app/geoip. Depuis la 0.19.0, aussi la ville et l'opérateur (deux bases du même éditeur), pour information
 * seulement : le blocage ne lit que la base des pays. Rien n'est envoyé à un service extérieur. Sans base : pays inconnu (null).
 * Repris de Hybride Manager (copie, rien n'est partagé).
 */
class GeoIp
{
    public const ATTRIBUTION = 'IP Geolocation by DB-IP';

    private ?Reader $reader = null;

    private bool $opened = false;

    /** @var array<string, ?Reader> bases « city » et « asn », ouvertes au premier besoin */
    private array $extra = [];

    /** @param  'country'|'city'|'asn'  $base */
    public static function path(string $base = 'country'): string
    {
        return storage_path('app/geoip/dbip-'.$base.'-lite.mmdb');
    }

    public function available(): bool
    {
        return is_file(self::path());
    }

    /** Code pays ISO à 2 lettres (« FR »), ou null (base absente, adresse privée ou inconnue). */
    public function country(?string $ip): ?string
    {
        if (blank($ip) || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        if (! $this->opened) {
            $this->opened = true;
            try {
                $this->reader = $this->available() ? new Reader(self::path()) : null;
            } catch (Throwable) {
                $this->reader = null;
            }
        }

        try {
            $code = $this->reader?->get($ip)['country']['iso_code'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    /** @return array{city: ?string, region: ?string} Lieu approximatif, noms de la base (en anglais). */
    public function place(?string $ip): array
    {
        $record = $this->lookup('city', $ip);

        return [
            'city' => $record['city']['names']['fr'] ?? $record['city']['names']['en'] ?? null,
            'region' => $record['subdivisions'][0]['names']['fr'] ?? $record['subdivisions'][0]['names']['en'] ?? null,
        ];
    }

    /** @return array{asn: ?int, name: ?string} Opérateur ou hébergeur de l'adresse. */
    public function network(?string $ip): array
    {
        $record = $this->lookup('asn', $ip);

        return ['asn' => $record['autonomous_system_number'] ?? null, 'name' => $record['autonomous_system_organization'] ?? null];
    }

    /** @return array<string, mixed> */
    private function lookup(string $base, ?string $ip): array
    {
        if (blank($ip) || self::isPrivate($ip) || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return [];
        }

        try {
            $this->extra[$base] ??= is_file(self::path($base)) ? new Reader(self::path($base)) : null;

            return (array) ($this->extra[$base]?->get($ip) ?? []);
        } catch (Throwable) {
            return [];
        }
    }

    /** « France », « États-Unis »… ; le code tel quel si le nom est inconnu. */
    public static function name(?string $code): string
    {
        if ($code === null || $code === '') {
            return 'Pays inconnu';
        }

        $name = class_exists(Locale::class) ? Locale::getDisplayRegion('-'.$code, 'fr') : '';

        return $name !== '' && $name !== $code ? $name : $code;
    }

    /** Adresse privée ou locale (poste de développement, réseau interne) : jamais géolocalisée. */
    public static function isPrivate(?string $ip): bool
    {
        return filled($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
