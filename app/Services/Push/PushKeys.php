<?php

namespace App\Services\Push;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;
use Minishlink\WebPush\VAPID;

/**
 * Clés VAPID de GAP (0.7.0) : tirées une fois sur le serveur (ensure()), clé privée chiffrée par APP_KEY dans
 * app_settings « push.vapid », jamais affichée. La clé publique est donnée au navigateur pour l'abonnement.
 * Changer les clés = tous les appareils à réabonner.
 */
class PushKeys
{
    public const SETTING = 'push.vapid';

    public static function ensure(): array
    {
        $stored = AppSetting::get(self::SETTING);
        if (is_array($stored) && isset($stored['public'], $stored['private'])) {
            return ['publicKey' => $stored['public'], 'privateKey' => Crypt::decryptString($stored['private'])];
        }

        $keys = VAPID::createVapidKeys();
        AppSetting::put(self::SETTING, ['public' => $keys['publicKey'], 'private' => Crypt::encryptString($keys['privateKey'])]);

        return $keys;
    }

    public static function publicKey(): string
    {
        return self::ensure()['publicKey'];
    }

    /** Authentification VAPID pour minishlink/web-push. */
    public static function auth(): array
    {
        $keys = self::ensure();

        return ['VAPID' => ['subject' => rtrim((string) config('app.url'), '/'), 'publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']]];
    }
}
