<?php

namespace App\Services\Calendar;

use App\Jobs\PushTaskToCalendar;
use App\Models\CalendarEvent;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Synchronisation avec Google Agenda, dans les deux sens.
 *
 * - pull() : relit les rendez-vous de la fenêtre window() dans calendar_events ; le créneau d'une tâche déplacé dans
 *   Google déplace la tâche (échéance, heure, durée) ; supprimé dans Google, la tâche perd son créneau (date gardée).
 *   Créneau inchangé dans Google depuis la copie locale mais différent de la tâche (0.21.0) : c'est GAP qui a changé,
 *   l'envoi est en attente ou a échoué ; la tâche est gardée et renvoyée.
 * - pushTask() : une tâche cochée « Créneau dans Google Agenda » et datée avec une heure a son événement, créé ou
 *   mis à jour ; décochée, sans heure ou supprimée, l'événement est retiré. Appelée par l'événement saved de Task
 *   (job PushTaskToCalendar), jamais pendant pull() (drapeau $applying : pas d'aller-retour sans fin).
 * - ensureChannel() : canal de notifications Google (webhook /webhooks/google-agenda), renouvelé avant expiration.
 */
class CalendarSync
{
    /** Vrai pendant que pull() modifie des tâches : leurs changements ne repartent pas vers Google. */
    public static bool $applying = false;

    public const DEFAULT_MINUTES = 60;

    public const DAYS_BEFORE = 14;

    public const DAYS_AFTER = 120;

    /** Durée de vie demandée pour un canal (Google plafonne à 7 jours pour les événements). */
    public const CHANNEL_TTL = 604800;

    /** Canal renouvelé quand il lui reste moins de ce temps. */
    public const CHANNEL_RENEW_HOURS = 36;

    public function __construct(private GoogleCalendar $google) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} [du, au[ */
    public static function window(): array
    {
        $today = CarbonImmutable::today();

        return [$today->subDays(self::DAYS_BEFORE), $today->addDays(self::DAYS_AFTER)];
    }

    /** @return array{events: int, moved: int, unlinked: int} */
    public function pull(): array
    {
        [$from, $to] = self::window();

        $readAt = CarbonImmutable::now();

        try {
            $items = $this->google->events($from, $to);
            $distant = $this->distantSlots($items, $from, $to);
            $result = DB::transaction(fn () => $this->store($items, $distant, $from, $to, $readAt));
        } catch (Throwable $e) {
            CalendarSettings::recordSync(false, $e instanceof CalendarException ? $e->getMessage() : 'Erreur : '.$e->getMessage());
            throw $e;
        }

        $parts = [$result['events'].' rendez-vous'];
        if ($result['moved']) {
            $parts[] = $result['moved'].' tâche(s) déplacée(s)';
        }
        if ($result['unlinked']) {
            $parts[] = $result['unlinked'].' créneau(x) supprimé(s) dans Google';
        }
        CalendarSettings::recordSync(true, implode(', ', $parts));

        return $result;
    }

    /** Crée, met à jour ou retire l'événement d'une tâche selon son état. */
    public function pushTask(Task $task): void
    {
        if (! CalendarSettings::connected()) {
            return;
        }

        $wanted = $task->exists && $task->calendar_wanted && $task->due_on && $task->due_time;

        if (! $wanted) {
            if ($task->calendar_event_id) {
                $this->google->delete($task->calendar_event_id);
                CalendarEvent::query()->where('google_id', $task->calendar_event_id)->delete();
                if ($task->exists) {
                    $this->quietly($task, ['calendar_event_id' => null]);
                }
            }

            return;
        }

        $payload = $this->payload($task);
        $event = null;
        if ($task->calendar_event_id) {
            try {
                $event = $this->google->patch($task->calendar_event_id, $payload);
            } catch (CalendarException $e) {
                if (! in_array($e->status, [404, 410], true)) {
                    throw $e;
                }
            }
        }
        $event ??= $this->google->insert($payload);

        if (($event['id'] ?? null) !== $task->calendar_event_id) {
            $this->quietly($task, ['calendar_event_id' => $event['id']]);
        }
        $this->saveEvent($event, $task->id);
    }

    /** Retire un événement (tâche supprimée). */
    public function deleteEvent(string $googleId): void
    {
        if (CalendarSettings::connected()) {
            $this->google->delete($googleId);
        }
        CalendarEvent::query()->where('google_id', $googleId)->delete();
    }

    /** Ouvre ou renouvelle le canal de notifications ; false si inutile (adresse non publique). */
    public function ensureChannel(bool $force = false): bool
    {
        $address = route('webhooks.google-calendar');
        if (! str_starts_with($address, 'https://') || ! config('gap.calendar.push', true)) {
            return false;
        }

        $current = CalendarSettings::channel();
        if (! $force && $current && CarbonImmutable::parse($current['expires_at'])->greaterThan(now()->addHours(self::CHANNEL_RENEW_HOURS))) {
            return true;
        }

        $id = (string) Str::uuid();
        $token = Str::random(48);
        $channel = $this->google->watch($id, $address, $token, self::CHANNEL_TTL);

        CalendarSettings::setChannel([
            'id' => $id,
            'resource_id' => (string) ($channel['resourceId'] ?? ''),
            'token_hash' => hash('sha256', $token),
            'expires_at' => isset($channel['expiration'])
                ? CarbonImmutable::createFromTimestampMs((int) $channel['expiration'])->toIso8601String()
                : now()->addSeconds(self::CHANNEL_TTL)->toIso8601String(),
        ]);

        // L'ancien canal se ferme après l'ouverture du nouveau : aucune notification perdue entre les deux.
        if ($current && $current['resource_id'] !== '') {
            try {
                $this->google->stopChannel($current['id'], $current['resource_id']);
            } catch (Throwable) {
                // Il expirera seul.
            }
        }

        return true;
    }

    public function stopChannel(): void
    {
        $current = CalendarSettings::channel();
        if ($current && $current['resource_id'] !== '') {
            try {
                $this->google->stopChannel($current['id'], $current['resource_id']);
            } catch (Throwable) {
                // Il expirera seul.
            }
        }
        CalendarSettings::setChannel(null);
    }

    /** Déconnexion : canal fermé, accès retiré, copies locales effacées (les événements restent dans Google). */
    public function disconnect(): void
    {
        $this->stopChannel();
        $this->google->revoke();
        CalendarSettings::forget();
        CalendarEvent::query()->delete();
        Task::query()->whereNotNull('calendar_event_id')->update(['calendar_event_id' => null]);
    }

    /**
     * Créneaux de tâches absents de la réponse, relus un par un, hors de la transaction. Une tâche close dont la date est
     * hors de la fenêtre n'est plus suivie (0.21.2) : sinon chaque ancienne tâche ajoute un appel à chaque lecture.
     *
     * @return array<string, ?array>
     */
    private function distantSlots(array $items, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Task::query()->whereNotNull('calendar_event_id')
            ->whereNotIn('calendar_event_id', array_column($items, 'id'))
            ->where(fn ($q) => $q->open()->orWhere(fn ($w) => $w->where('due_on', '>=', $from->toDateString())->where('due_on', '<', $to->toDateString())))
            ->pluck('calendar_event_id')
            ->mapWithKeys(fn (string $id) => [$id => $this->google->event($id)])->all();
    }

    /** @return array{events: int, moved: int, unlinked: int} */
    private function store(array $items, array $distant, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $readAt): array
    {
        $seen = [];
        $moved = 0;
        $unlinked = 0;
        $tasks = Task::query()->whereNotNull('calendar_event_id')->get()->keyBy('calendar_event_id');
        // Lues avant les suppressions ci-dessous : elles disent si c'est Google qui a changé (movedInGoogle()).
        $copies = CalendarEvent::query()->whereIn('google_id', $tasks->keys())->get()->keyBy('google_id');

        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id === '' || ($item['status'] ?? '') === 'cancelled') {
                continue;
            }
            $task = $tasks->get($id);
            $seen[$id] = true;
            if ($copies->get($id)?->updated_at?->greaterThan($readAt)) {
                continue; // créneau envoyé par GAP pendant la lecture : la réponse de Google est déjà périmée
            }
            if ($task && $this->reconcile($task, $item, $copies->get($id))) {
                $moved++;
            }
            $this->saveEvent($item, $task?->id);
        }

        // Copies locales de la fenêtre absentes de la réponse : supprimées ou sorties de la fenêtre.
        CalendarEvent::query()->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->whereNotIn('google_id', array_keys($seen) ?: [''])->delete();

        // Créneaux de tâches absents de la fenêtre : déplacés loin, ou supprimés dans Google.
        foreach ($tasks as $id => $task) {
            if (isset($seen[$id]) || ! array_key_exists($id, $distant)) {
                continue;
            }
            $item = $distant[$id];
            if ($item === null || ($item['status'] ?? '') === 'cancelled') {
                $this->quietly($task, ['calendar_event_id' => null, 'calendar_wanted' => false]);
                CalendarEvent::query()->where('google_id', $id)->delete();
                $unlinked++;
            } else {
                if ($this->reconcile($task, $item, $copies->get($id))) {
                    $moved++;
                }
                $this->saveEvent($item, $task->id);
            }
        }

        return ['events' => count($seen), 'moved' => $moved, 'unlinked' => $unlinked];
    }

    /** Tâche et créneau différents : celui des deux qui a changé l'emporte (Google si les deux). Vrai si la tâche a bougé. */
    private function reconcile(Task $task, array $item, ?CalendarEvent $copy): bool
    {
        if ($copy === null || $this->movedInGoogle($item, $copy)) {
            return $this->applyToTask($task, $item);
        }
        if ($this->changes($task, $item) !== []) {
            PushTaskToCalendar::dispatch($task->id)->afterCommit();
        }

        return false;
    }

    private function movedInGoogle(array $item, CalendarEvent $copy): bool
    {
        [$start, $end, $allDay] = $this->times($item);

        return $start !== null && ($allDay !== $copy->all_day || ! $start->equalTo($copy->starts_at) || ! $end->equalTo($copy->ends_at));
    }

    /** Recopie dans la tâche la date, l'heure et la durée de son créneau ; vrai si elle a bougé. */
    private function applyToTask(Task $task, array $item): bool
    {
        $changes = $this->changes($task, $item);
        if ($changes === []) {
            return false;
        }

        $this->quietly($task, $changes);

        return true;
    }

    /** Ce qui changerait dans la tâche pour suivre son créneau ; vide si tout est pareil. */
    private function changes(Task $task, array $item): array
    {
        [$start, $end, $allDay] = $this->times($item);
        if (! $start) {
            return [];
        }

        $changes = [
            'due_on' => $start->toDateString(),
            'due_time' => $allDay ? null : $start->format('H:i'),
            'calendar_minutes' => $allDay ? $task->calendar_minutes : max(5, (int) $start->diffInMinutes($end)),
        ];

        $same = $task->due_on?->toDateString() === $changes['due_on']
            && ($task->due_time ? substr((string) $task->due_time, 0, 5) : null) === $changes['due_time']
            && self::minutes($task->calendar_minutes) === self::minutes($changes['calendar_minutes']);

        return $same ? [] : $changes;
    }

    /** Durée réelle du créneau : sans durée, celle par défaut (sinon l'écart renverrait le créneau à chaque lecture). */
    private static function minutes(?int $minutes): int
    {
        return max(5, $minutes ?: self::DEFAULT_MINUTES);
    }

    private function saveEvent(array $item, ?int $taskId): void
    {
        [$start, $end, $allDay] = $this->times($item);
        if (! $start || empty($item['id'])) {
            return;
        }

        CalendarEvent::query()->updateOrCreate(['google_id' => $item['id']], [
            'summary' => mb_substr((string) ($item['summary'] ?? '(sans titre)'), 0, 500),
            'location' => isset($item['location']) ? mb_substr((string) $item['location'], 0, 500) : null,
            'starts_at' => $start,
            'ends_at' => $end,
            'all_day' => $allDay,
            'html_link' => isset($item['htmlLink']) ? mb_substr((string) $item['htmlLink'], 0, 1000) : null,
            'task_id' => $taskId,
        ]);
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: bool} début, fin (heure de Paris), journée entière */
    private function times(array $item): array
    {
        $tz = config('app.timezone');
        if (isset($item['start']['dateTime'])) {
            $start = CarbonImmutable::parse($item['start']['dateTime'])->setTimezone($tz);
            $end = isset($item['end']['dateTime']) ? CarbonImmutable::parse($item['end']['dateTime'])->setTimezone($tz) : $start->addHour();

            return [$start, $end, false];
        }
        if (isset($item['start']['date'])) {
            $start = CarbonImmutable::parse($item['start']['date'], $tz)->startOfDay();
            $end = isset($item['end']['date']) ? CarbonImmutable::parse($item['end']['date'], $tz)->startOfDay() : $start->addDay();

            return [$start, $end, true];
        }

        return [null, null, false];
    }

    private function payload(Task $task): array
    {
        $tz = config('app.timezone');
        $start = CarbonImmutable::parse($task->due_on->toDateString().' '.substr((string) $task->due_time, 0, 5), $tz);
        $end = $start->addMinutes($task->calendar_minutes ?: self::DEFAULT_MINUTES);
        // Adresse écrite à la main : le job tourne hors de Filament (pas de panneau courant pour getUrl()).
        $url = url($task->path());

        return [
            'summary' => $task->name,
            'description' => trim(($task->client ? 'Client : '.$task->client->name."\n" : '').'Tâche dans GAP : '.$url),
            'start' => ['dateTime' => $start->toRfc3339String(), 'timeZone' => $tz],
            'end' => ['dateTime' => $end->toRfc3339String(), 'timeZone' => $tz],
            'source' => ['title' => 'GAP', 'url' => $url],
            'extendedProperties' => ['private' => ['gap_task' => (string) $task->id]],
        ];
    }

    /** Modifie une tâche sans renvoyer le changement vers Google. */
    private function quietly(Task $task, array $changes): void
    {
        $previous = self::$applying;
        self::$applying = true;
        try {
            $task->forceFill($changes)->save();
        } finally {
            self::$applying = $previous;
        }
    }
}
