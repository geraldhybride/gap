<?php

namespace App\Services\Time;

use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Chronos et saisies de temps (0.8.0 : plusieurs chronos ouverts à la fois, chacun en marche ou en pause ; ils se
 * cumulent). Facturable par défaut, sauf pour un client interne (HC, Nematis) ou sans client.
 */
class TimeTracker
{
    /** Chronos ouverts (en marche ou en pause), le plus récent d'abord. */
    public function open(): Collection
    {
        return TimeEntry::query()->running()->with(['task', 'client'])->latest('started_at')->latest('id')->get();
    }

    /** Chrono ouvert de cette tâche (ou de ce client, sans tâche), s'il y en a un. */
    public function openFor(?Task $task, ?Client $client = null): ?TimeEntry
    {
        return TimeEntry::query()->running()
            ->when($task, fn ($q) => $q->where('task_id', $task->id), fn ($q) => $q->whereNull('task_id')->where('client_id', $client?->id))
            ->latest('started_at')->first();
    }

    /**
     * Démarre un chrono sur une tâche (ou un client). Les autres chronos continuent. Si cette tâche a déjà un chrono
     * ouvert, il est repris (s'il était en pause) au lieu d'en ouvrir un second.
     */
    public function start(?Task $task, ?Client $client = null, ?bool $billable = null): TimeEntry
    {
        $client ??= $task?->client;
        if (! $task && ! $client) {
            throw new InvalidArgumentException('Une tâche ou un client est nécessaire.');
        }

        return DB::transaction(function () use ($task, $client, $billable) {
            if ($existing = $this->openFor($task, $client)) {
                return $this->resume($existing);
            }

            return TimeEntry::create([
                'task_id' => $task?->id,
                'client_id' => $client?->id,
                'started_at' => CarbonImmutable::now(),
                'billable' => $billable ?? self::defaultBillable($client),
                'source' => 'chrono',
            ]);
        });
    }

    /** Met un chrono en pause (sans effet s'il l'est déjà ou s'il est arrêté). */
    public function pause(TimeEntry $entry): TimeEntry
    {
        if ($entry->isRunning() && ! $entry->isPaused()) {
            $entry->update(['paused_at' => CarbonImmutable::now()]);
        }

        return $entry;
    }

    /** Reprend un chrono en pause : la durée de la pause est retirée du temps compté. */
    public function resume(TimeEntry $entry): TimeEntry
    {
        if ($entry->isPaused()) {
            $entry->update([
                'paused_seconds' => (int) $entry->paused_seconds + (int) $entry->paused_at->diffInSeconds(CarbonImmutable::now(), true),
                'paused_at' => null,
            ]);
        }

        return $entry;
    }

    /**
     * Arrête un chrono, à maintenant ou à l'heure donnée (chrono oublié) ; en pause, il s'arrête au début de la pause.
     * Au moins une minute ; une note facultative s'ajoute à la saisie.
     */
    public function stop(TimeEntry $entry, ?CarbonImmutable $at = null, ?string $note = null): TimeEntry
    {
        if (! $entry->isRunning()) {
            return $entry;
        }
        // L'extension Chrome envoie l'heure de fin en UTC : enregistrée, comme le reste, à l'heure de Paris.
        $end = ($at ?? $entry->paused_at ?? CarbonImmutable::now())->setTimezone(config('app.timezone'));
        if ($entry->paused_at && $end->greaterThan($entry->paused_at)) {
            $end = $entry->paused_at;
        }
        if ($end->lessThan($entry->started_at)) {
            throw new InvalidArgumentException('La fin ne peut pas précéder le début ('.$entry->started_at->timezone(config('app.timezone'))->format('d/m à H:i').').');
        }

        $seconds = max(0, (int) $entry->started_at->diffInSeconds($end, true) - (int) $entry->paused_seconds);
        $entry->update([
            'ended_at' => $end,
            'paused_at' => null,
            'minutes' => max(1, intdiv($seconds, 60)),
            'note' => filled($note) ? trim((string) $note) : $entry->note,
        ]);

        return $entry;
    }

    /** Saisie à la main : durée en minutes, le jour donné (heure de début facultative). */
    public function log(?Task $task, ?Client $client, CarbonImmutable $day, int $minutes, ?bool $billable = null, ?string $note = null, ?string $startTime = null): TimeEntry
    {
        $client ??= $task?->client;
        if ($minutes < 1) {
            throw new InvalidArgumentException('La durée doit être d\'au moins une minute.');
        }
        $start = $startTime ? $day->setTimeFromTimeString($startTime) : $day->setTime(12, 0);

        return TimeEntry::create([
            'task_id' => $task?->id,
            'client_id' => $client?->id,
            'started_at' => $start,
            'ended_at' => $startTime ? $start->addMinutes($minutes) : null,
            'minutes' => $minutes,
            'billable' => $billable ?? self::defaultBillable($client),
            'source' => 'manual',
            'note' => $note,
        ]);
    }

    public static function defaultBillable(?Client $client): bool
    {
        return $client !== null && ! $client->is_internal;
    }
}
