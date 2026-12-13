<?php

namespace App\Services\Calendar;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Connexion à Google Agenda : jeton de renouvellement (accès hors connexion, chiffré avec APP_KEY, jamais réaffiché),
 * compte connecté, dernière synchronisation, canal de notifications (empreinte du jeton seulement).
 */
final class CalendarSettings
{
    public static function refreshToken(): ?string
    {
        $stored = AppSetting::get('calendar.refresh_token');
        if (! is_string($stored) || $stored === '') {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null;
        }
    }

    public static function connect(string $refreshToken, string $email): void
    {
        AppSetting::put('calendar.refresh_token', Crypt::encryptString($refreshToken));
        AppSetting::put('calendar.account', ['email' => $email, 'at' => now()->toIso8601String()]);
    }

    public static function forget(): void
    {
        foreach (['calendar.refresh_token', 'calendar.account', 'calendar.channel', 'calendar.last_sync'] as $key) {
            AppSetting::put($key, null);
        }
    }

    public static function connected(): bool
    {
        return self::refreshToken() !== null;
    }

    /** @return array{email: string, at: string}|null */
    public static function account(): ?array
    {
        return AppSetting::get('calendar.account');
    }

    /** @return array{at: string, ok: bool, message: string}|null */
    public static function lastSync(): ?array
    {
        return AppSetting::get('calendar.last_sync');
    }

    public static function recordSync(bool $ok, string $message): void
    {
        AppSetting::put('calendar.last_sync', ['at' => now()->toIso8601String(), 'ok' => $ok, 'message' => $message]);
    }

    /** @return array{id: string, resource_id: string, token_hash: string, expires_at: string}|null */
    public static function channel(): ?array
    {
        return AppSetting::get('calendar.channel');
    }

    public static function setChannel(?array $channel): void
    {
        AppSetting::put('calendar.channel', $channel);
    }
}
