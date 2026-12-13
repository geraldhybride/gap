<?php

namespace App\Jobs;

use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Envoie le créneau d'une tâche dans Google Agenda (création, déplacement, retrait). Tâche supprimée depuis :
 * $eventId = événement à retirer. Un échec est noté dans la dernière synchronisation (Réglages › Connexions).
 */
class PushTaskToCalendar implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $taskId, public ?string $eventId = null) {}

    public function handle(CalendarSync $sync): void
    {
        if (! CalendarSettings::connected()) {
            return;
        }

        try {
            $task = Task::find($this->taskId);
            if ($task) {
                $sync->pushTask($task);
            } elseif ($this->eventId) {
                $sync->deleteEvent($this->eventId);
            }
        } catch (Throwable $e) {
            CalendarSettings::recordSync(false, 'Créneau de la tâche n° '.$this->taskId.' non envoyé : '.$e->getMessage());
            throw $e;
        }
    }
}
