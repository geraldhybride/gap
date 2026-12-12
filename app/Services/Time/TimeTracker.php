<?php

namespace App\Services\Time;

use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Chrono et saisies de temps. Un seul chrono à la fois : en démarrer un arrête celui qui tourne. Facturable par
 * défaut, sauf pour un client interne (HC, Nematis) ou sans client.
 */
class TimeTracker
{
    public function running(): ?TimeEntry
    {
        return TimeEntry::query()->running()->with(['task', 'client'])->latest('started_at')->first();
    }

    /** Démarre le chrono sur une tâche (ou un client) ; renvoie [nouveau chrono, chrono arrêté ou null]. */
    public function start(?Task $task, ?Client $client = null, ?bool $billable = null): array
    {
        $client ??= $task?->client;
        if (! $task && ! $client) {
            throw new InvalidArgumentException('Une tâche ou un client est nécessaire.');
        }

        return DB::transaction(function () use ($task, $client, $billable) {
            $stopped = $this->running();
            if ($stopped) {
                $this->stop($stopped);
            }

            $entry = TimeEntry::create([
                'task_id' => $task?->id,
                'client_id' => $client?->id,
                'started_at' => CarbonImmutable::now(),
                'billable' => $billable ?? self::defaultBillable($client),
                'source' => 'chrono',
            ]);

            return [$entry, $stopped];
        });
    }

    /** Arrête un chrono, à maintenant ou à l'heure donnée (chrono oublié) ; au moins une minute. */
    public function stop(TimeEntry $entry, ?CarbonImmutable $at = null): TimeEntry
    {
        if (! $entry->isRunning()) {
            return $entry;
        }
        $end = $at ?? CarbonImmutable::now();
        if ($end->lessThan($entry->started_at)) {
            throw new InvalidArgumentException('La fin ne peut pas précéder le début ('.$entry->started_at->timezone(config('app.timezone'))->format('d/m à H:i').').');
        }

        $entry->update(['ended_at' => $end, 'minutes' => max(1, (int) $entry->started_at->diffInMinutes($end, true))]);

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
