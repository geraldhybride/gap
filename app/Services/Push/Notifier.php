<?php

namespace App\Services\Push;

use App\Models\AppSetting;
use App\Models\PushSubscription;
use App\Models\SentNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notifications de GAP sur les appareils abonnés (0.7.0). Types (cases de Réglages › Notifications, réglage
 * « push.types », tous actifs par défaut) : TYPES. Une notification de même clé n'est jamais envoyée deux fois
 * (table sent_notifications, clé unique). Les textes restent courts : jamais de contenu de compte rendu.
 */
class Notifier
{
    public const TYPES = [
        'due' => ['Échéance proche', 'Une tâche à heure fixe arrive dans 30 minutes.'],
        'late' => ['Tâches en retard', 'Chaque matin à 8 h, s\'il y a des tâches en retard (avec les tâches du jour).'],
        'commitments' => ['Point des engagements', 'Chaque matin à 8 h : dates promises à J-7, J-3, J-1 et le jour même, engagements à commencer aujourd\'hui au plus tard.'],
        'commitment_alert' => ['Engagement intenable', 'Dès qu\'un engagement devient intenable ou dépasse sa date promise (de 7 h à 21 h).'],
        'timer' => ['Chrono oublié', 'Le chrono tourne depuis plus de 4 heures, ou depuis la veille.'],
        'report' => ['Compte rendu d\'agent', 'Un agent ou Claude a déposé un compte rendu.'],
        'request' => ['Idée de Claude', 'Claude ou un agent a déposé une demande de fonctionnalité pour GAP.'],
        'test' => ['Essai', 'Notification d\'essai envoyée depuis cet écran.'],
    ];

    public const SETTING = 'push.types';

    public function __construct(private PushSender $sender) {}

    public static function enabledTypes(): array
    {
        $saved = AppSetting::get(self::SETTING);

        return is_array($saved) ? array_values(array_intersect(array_keys(self::TYPES), [...$saved, 'test'])) : array_keys(self::TYPES);
    }

    public static function isEnabled(string $type): bool
    {
        return in_array($type, self::enabledTypes(), true);
    }

    /** Envoie (une seule fois par $key) ; null = type coupé, déjà envoyé ou aucun appareil. */
    public function notify(string $type, string $key, string $title, string $body, string $url = '/'): ?SentNotification
    {
        if (! self::isEnabled($type) || ! PushSubscription::query()->exists()) {
            return null;
        }

        try {
            $sent = SentNotification::query()->create(['key' => Str::limit($key, 180, ''), 'type' => $type,
                'title' => Str::limit($title, 180, ''), 'body' => Str::limit($body, 300), 'url' => $url]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        try {
            $sent->delivered = $this->sender->send(PushSubscription::query()->get(), [
                'title' => $sent->title,
                'body' => $sent->body,
                'url' => url($url),
                'tag' => $type.'-'.$sent->id,
            ]);
        } catch (Throwable $e) {
            // Envoi impossible : la trace « déjà envoyée » est retirée, le prochain passage réessaie (0.21.2).
            report($e);
            $sent->delete();

            return null;
        }
        $sent->save();

        return $sent;
    }
}
