<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Appareil abonné aux notifications de GAP (Web Push, 0.7.0) : adresse du service de notification du navigateur
 * (endpoint, identifiée par son empreinte) et clés de chiffrement du navigateur. Retiré quand le service répond que
 * l'abonnement n'existe plus (404 / 410).
 */
class PushSubscription extends Model
{
    protected $fillable = ['endpoint_hash', 'endpoint', 'public_key', 'auth_token', 'content_encoding', 'device', 'last_success_at', 'failures'];

    protected $hidden = ['endpoint', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return ['last_success_at' => 'immutable_datetime'];
    }

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /** « iPhone », « Android », « Windows »… tiré du navigateur, pour reconnaître l'appareil dans la liste. */
    public static function deviceFrom(?string $userAgent): string
    {
        $ua = (string) $userAgent;

        return match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Appareil',
        }.match (true) {
            str_contains($ua, 'Edg/') => ' · Edge',
            str_contains($ua, 'Firefox/') => ' · Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => ' · Chrome',
            str_contains($ua, 'Safari/') => ' · Safari',
            default => '',
        };
    }
}
