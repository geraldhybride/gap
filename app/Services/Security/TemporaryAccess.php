<?php

namespace App\Services\Security;

use App\Models\AppSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Lien de secours du blocage hors France (déplacement à l'étranger, VPN) : ouvert depuis une adresse refusée, il
 * laisse passer cette adresse seule pendant MINUTES minutes (la connexion Google reste obligatoire). Le lien contient
 * un secret dont seule l'empreinte est gardée ; en créer un nouveau rend l'ancien inutilisable. Chaque utilisation
 * est notée. Repris de Hybride Manager.
 */
final class TemporaryAccess
{
    public const MINUTES = 10;

    private const SETTING = 'security.bypass';

    private const USES = 'security.bypass_uses';

    /** Nouveau lien ; l'ancien ne fonctionne plus. */
    public static function newLink(): string
    {
        $token = Str::random(48);
        AppSetting::put(self::SETTING, ['hash' => hash('sha256', $token), 'created_at' => now()->toIso8601String()]);

        return route('access.bypass', ['token' => $token]);
    }

    public static function exists(): bool
    {
        return ! empty(AppSetting::get(self::SETTING)['hash'] ?? null);
    }

    public static function createdAt(): ?CarbonImmutable
    {
        $at = AppSetting::get(self::SETTING)['created_at'] ?? null;

        return $at ? CarbonImmutable::parse($at) : null;
    }

    public static function valid(string $token): bool
    {
        $hash = AppSetting::get(self::SETTING)['hash'] ?? null;

        return is_string($hash) && $hash !== '' && hash_equals($hash, hash('sha256', $token));
    }

    /** Ouvre l'accès à cette adresse pour MINUTES minutes et note l'utilisation. */
    public static function grant(string $ip): CarbonImmutable
    {
        $until = CarbonImmutable::now()->addMinutes(self::MINUTES);
        Cache::put(self::key($ip), $until->toIso8601String(), $until);

        $uses = (array) AppSetting::get(self::USES, []);
        array_unshift($uses, ['ip' => $ip, 'at' => now()->toIso8601String()]);
        AppSetting::put(self::USES, array_slice($uses, 0, 20));
        Log::warning('Lien de secours utilisé', ['ip' => $ip, 'jusqua' => $until->toIso8601String()]);

        return $until;
    }

    public static function active(?string $ip): bool
    {
        return $ip !== null && Cache::has(self::key($ip));
    }

    /** @return list<array{ip: string, at: string}> dernières utilisations, la plus récente d'abord */
    public static function uses(): array
    {
        return array_values((array) AppSetting::get(self::USES, []));
    }

    private static function key(string $ip): string
    {
        return 'access_temporary:'.$ip;
    }
}
