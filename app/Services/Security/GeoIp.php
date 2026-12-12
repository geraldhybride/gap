<?php

namespace App\Services\Security;

use Locale;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Pays d'une adresse IP, lu dans la base gratuite « DB-IP Lite » (pays, licence CC BY 4.0 : mention
 * « IP Geolocation by DB-IP » là où le pays est affiché), téléchargée chaque mois par geoip:update dans
 * storage/app/geoip. Rien n'est envoyé à un service extérieur. Sans base : pays inconnu (null).
 * Repris de Hybride Manager (copie, rien n'est partagé).
 */
class GeoIp
{
    public const ATTRIBUTION = 'IP Geolocation by DB-IP';

    private ?Reader $reader = null;

    private bool $opened = false;

    public static function path(): string
    {
        return storage_path('app/geoip/dbip-country-lite.mmdb');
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
