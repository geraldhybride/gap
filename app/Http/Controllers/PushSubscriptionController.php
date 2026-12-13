<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Abonnement d'un appareil aux notifications (0.7.0), appelé par public/js/gap/push.js depuis Réglages ›
 * Notifications (compte connecté, CSRF). Le même appareil réabonné remplace sa ligne (empreinte de l'adresse).
 */
class PushSubscriptionController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);

        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashOf($data['endpoint'])],
            ['endpoint' => $data['endpoint'], 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm', 'device' => PushSubscription::deviceFrom($request->userAgent()),
                'failures' => 0],
        );

        return response()->json(['ok' => true, 'id' => $subscription->id, 'device' => $subscription->device]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');
        $deleted = $endpoint !== '' ? PushSubscription::query()->where('endpoint_hash', PushSubscription::hashOf($endpoint))->delete() : 0;

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }
}
