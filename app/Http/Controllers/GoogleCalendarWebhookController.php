<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshCalendar;
use App\Services\Calendar\CalendarSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Notification de Google Agenda (canal ouvert par CalendarSync::ensureChannel()). Google n'envoie pas le contenu :
 * seulement « quelque chose a changé ». Canal et jeton contrôlés (empreinte), puis relecture en file d'attente.
 * Ouverte hors de France (RestrictToFrance::OPEN_PATHS : webhooks/*) et hors CSRF.
 */
class GoogleCalendarWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $channel = CalendarSettings::channel();
        $id = (string) $request->header('X-Goog-Channel-ID');
        $token = (string) $request->header('X-Goog-Channel-Token');

        if (! $channel || ! hash_equals($channel['id'], $id) || ! hash_equals($channel['token_hash'], hash('sha256', $token))) {
            return response('', 403);
        }

        // « sync » = simple confirmation à l'ouverture du canal.
        if ($request->header('X-Goog-Resource-State') !== 'sync') {
            RefreshCalendar::dispatch();
        }

        return response('', 204);
    }
}
