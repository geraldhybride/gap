<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Envoi Web Push (0.7.0) par minishlink/web-push. Remplacé par un faux dans les tests (contrat : send()).
 * Renvoie le nombre d'appareils touchés ; un abonnement expiré (404 / 410) est supprimé, un autre échec compté.
 */
class PushSender
{
    public function send(iterable $subscriptions, array $payload): int
    {
        $webPush = new WebPush(PushKeys::auth(), ['TTL' => 3600, 'urgency' => 'high']);
        $webPush->setReuseVAPIDHeaders(true);
        $byEndpoint = [];
        foreach ($subscriptions as $subscription) {
            $byEndpoint[$subscription->endpoint] = $subscription;
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding ?: 'aes128gcm',
            ]), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $delivered = 0;
        foreach ($webPush->flush() as $report) {
            $subscription = $byEndpoint[$report->getEndpoint()] ?? null;
            if (! $subscription instanceof PushSubscription) {
                continue;
            }
            if ($report->isSuccess()) {
                $delivered++;
                $subscription->forceFill(['last_success_at' => now(), 'failures' => 0])->save();
            } elseif ($report->isSubscriptionExpired()) {
                $subscription->delete();
            } else {
                $subscription->increment('failures');
            }
        }

        return $delivered;
    }
}
