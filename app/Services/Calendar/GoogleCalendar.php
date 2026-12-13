<?php

namespace App\Services\Calendar;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * API Google Agenda v3 sur l'agenda principal du compte connecté (portée calendar.events), par le client HTTP de
 * Laravel. Jeton d'accès renouvelé à partir du jeton hors connexion (CalendarSettings), gardé en cache.
 */
class GoogleCalendar
{
    public const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    private const BASE = 'https://www.googleapis.com/calendar/v3';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const CACHE_KEY = 'calendar.access_token';

    /**
     * Événements (récurrences dépliées) qui touchent [du, au[, toutes pages lues.
     *
     * @return list<array<string, mixed>>
     */
    public function events(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $items = [];
        $page = null;
        do {
            $data = $this->send('get', '/calendars/primary/events', array_filter([
                'timeMin' => $from->toRfc3339String(),
                'timeMax' => $to->toRfc3339String(),
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'maxResults' => 250,
                'timeZone' => config('app.timezone'),
                'pageToken' => $page,
            ]));
            array_push($items, ...($data['items'] ?? []));
            $page = $data['nextPageToken'] ?? null;
        } while ($page);

        return $items;
    }

    /** Un événement, ou null s'il n'existe plus (404, 410). */
    public function event(string $id): ?array
    {
        try {
            return $this->send('get', '/calendars/primary/events/'.rawurlencode($id), ['timeZone' => config('app.timezone')]);
        } catch (CalendarException $e) {
            if (in_array($e->status, [404, 410], true)) {
                return null;
            }
            throw $e;
        }
    }

    public function insert(array $event): array
    {
        return $this->send('post', '/calendars/primary/events', $event);
    }

    public function patch(string $id, array $event): array
    {
        return $this->send('patch', '/calendars/primary/events/'.rawurlencode($id), $event);
    }

    /** Supprime un événement ; déjà supprimé = rien à faire. */
    public function delete(string $id): void
    {
        try {
            $this->send('delete', '/calendars/primary/events/'.rawurlencode($id));
        } catch (CalendarException $e) {
            if (! in_array($e->status, [404, 410], true)) {
                throw $e;
            }
        }
    }

    /** Ouvre un canal de notifications vers $address (Google rappelle à chaque changement de l'agenda). */
    public function watch(string $channelId, string $address, string $token, int $ttlSeconds): array
    {
        return $this->send('post', '/calendars/primary/events/watch', [
            'id' => $channelId,
            'type' => 'web_hook',
            'address' => $address,
            'token' => $token,
            'params' => ['ttl' => (string) $ttlSeconds],
        ]);
    }

    public function stopChannel(string $channelId, string $resourceId): void
    {
        try {
            $this->send('post', '/channels/stop', ['id' => $channelId, 'resourceId' => $resourceId]);
        } catch (CalendarException $e) {
            if (! in_array($e->status, [404, 410], true)) {
                throw $e;
            }
        }
    }

    /** Retire l'accès accordé à GAP dans le compte Google (déconnexion). */
    public function revoke(): void
    {
        $token = CalendarSettings::refreshToken();
        if ($token) {
            try {
                Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
            } catch (ConnectionException) {
                // Accès retiré côté GAP quoi qu'il arrive ; il reste visible dans le compte Google.
            }
        }
        Cache::forget(self::CACHE_KEY);
    }

    public function accessToken(): string
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $refresh = CalendarSettings::refreshToken();
        if (! $refresh) {
            throw new CalendarException('Google Agenda n\'est pas connecté.');
        }

        try {
            $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'refresh_token' => $refresh,
                'grant_type' => 'refresh_token',
            ]);
        } catch (ConnectionException) {
            throw new CalendarException('Google ne répond pas (jeton d\'accès).');
        }

        if ($response->failed()) {
            $error = (string) $response->json('error');
            throw new CalendarException($error === 'invalid_grant'
                ? 'L\'accès à Google Agenda a été retiré ou a expiré : reconnectez l\'agenda dans Réglages › Connexions.'
                : 'Jeton d\'accès refusé par Google ('.($error ?: $response->status()).').', $response->status());
        }

        $token = (string) $response->json('access_token');
        Cache::put(self::CACHE_KEY, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    private function send(string $method, string $path, array $data = []): array
    {
        try {
            $response = $this->request()->{$method}(self::BASE.$path, $data);
        } catch (ConnectionException) {
            throw new CalendarException('Google Agenda ne répond pas.');
        }

        if ($response->status() === 401) {
            Cache::forget(self::CACHE_KEY);
        }

        if ($response->failed()) {
            throw new CalendarException($this->message($response), $response->status());
        }

        return $response->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(30);
    }

    private function message(Response $response): string
    {
        $reason = (string) ($response->json('error.errors.0.reason') ?? '');
        $text = (string) ($response->json('error.message') ?? '');

        return match (true) {
            $reason === 'accessNotConfigured' || str_contains($text, 'has not been used in project') || str_contains($text, 'is disabled') => 'L\'API Google Calendar n\'est pas activée dans le projet Google Cloud de la connexion.',
            $response->status() === 403 => 'Google Agenda refuse l\'accès ('.($reason ?: 'droits insuffisants').').',
            default => 'Erreur de Google Agenda ('.$response->status().($text !== '' ? ' : '.mb_substr($text, 0, 200) : '').').',
        };
    }
}
