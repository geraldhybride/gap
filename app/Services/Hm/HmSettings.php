<?php

namespace App\Services\Hm;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Connexion à l'API en lecture de Hybride Manager : adresse et clé (chiffrée avec APP_KEY, jamais réaffichée).
 * La clé se crée dans HM par « php artisan gap:cle-api ».
 */
final class HmSettings
{
    public const DEFAULT_URL = 'https://hybride.app';

    public static function url(): string
    {
        return rtrim((string) AppSetting::get('hm.url', self::DEFAULT_URL), '/');
    }

    public static function setUrl(string $url): void
    {
        AppSetting::put('hm.url', rtrim(trim($url), '/'));
    }

    public static function apiKey(): ?string
    {
        $stored = AppSetting::get('hm.api_key');
        if (! is_string($stored) || $stored === '') {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null;
        }
    }

    public static function setApiKey(?string $key): void
    {
        AppSetting::put('hm.api_key', filled($key) ? Crypt::encryptString(trim($key)) : null);
    }

    public static function configured(): bool
    {
        return self::apiKey() !== null;
    }

    /** @return array{at: string, ok: bool, message: string}|null */
    public static function lastSync(): ?array
    {
        $last = AppSetting::get('hm.last_sync');

        return is_array($last) ? $last : null;
    }

    public static function recordSync(bool $ok, string $message): void
    {
        AppSetting::put('hm.last_sync', ['at' => now()->toIso8601String(), 'ok' => $ok, 'message' => $message]);
    }
}
