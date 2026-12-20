<?php

namespace App\Services\Push;

use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Models\AgentReport;
use App\Models\FeatureRequest;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;

/**
 * Rappels de GAP (0.7.0), vus par « notifications:envoyer » toutes les 5 minutes :
 * - due : tâche ouverte à heure fixe aujourd'hui, qui commence dans DUE_MINUTES minutes au plus ;
 * - late : chaque matin à partir de MORNING (jusqu'à MORNING_UNTIL), s'il y a des tâches en retard ;
 * - timer : chrono oublié (TimeEntry::isForgotten), une fois par chrono.
 * Le compte rendu d'agent part à son dépôt (report()), par la file d'attente.
 */
class Reminders
{
    public const DUE_MINUTES = 30;

    public const MORNING = '08:00';

    public const MORNING_UNTIL = '11:00';

    public function __construct(private Notifier $notifier) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return $this->due($now) + $this->late($now) + $this->timer($now);
    }

    private function due(CarbonImmutable $now): int
    {
        $sent = 0;
        $tasks = Task::query()->open()->with('client')->whereDate('due_on', $now->toDateString())->whereNotNull('due_time')->get();
        foreach ($tasks as $task) {
            $at = $now->setTimeFromTimeString(substr((string) $task->due_time, 0, 5));
            if ($at->lessThan($now) || $at->greaterThan($now->addMinutes(self::DUE_MINUTES))) {
                continue;
            }
            $title = 'À '.$at->format('H:i').' : '.$task->name;
            $body = $task->client ? $task->client->name : 'Tâche sans client';
            $sent += (int) (bool) $this->notifier->notify('due', 'due:'.$task->id.':'.$at->format('Y-m-d H:i'), $title, $body,
                '/taches/liste?tableAction=edit&tableActionRecord='.$task->id);
        }

        return $sent;
    }

    private function late(CarbonImmutable $now): int
    {
        $time = $now->format('H:i');
        if ($time < self::MORNING || $time >= self::MORNING_UNTIL) {
            return 0;
        }
        $late = Task::query()->open()->whereNotNull('due_on')->whereDate('due_on', '<', $now->toDateString())->count();
        if ($late === 0) {
            return 0;
        }
        $today = Task::query()->open()->whereDate('due_on', $now->toDateString())->count();
        $title = $late === 1 ? '1 tâche en retard' : $late.' tâches en retard';
        $body = match ($today) {
            0 => 'Rien d\'autre à échéance aujourd\'hui.',
            1 => 'Et 1 tâche à échéance aujourd\'hui.',
            default => 'Et '.$today.' tâches à échéance aujourd\'hui.',
        };

        return (int) (bool) $this->notifier->notify('late', 'late:'.$now->toDateString(), $title, $body, '/taches/liste');
    }

    private function timer(CarbonImmutable $now): int
    {
        $sent = 0;
        foreach (TimeEntry::query()->running()->with(['task', 'client'])->oldest('started_at')->get() as $entry) {
            if (! $entry->isForgotten($now)) {
                continue;
            }
            $what = $entry->task?->name ?? $entry->client?->name ?? 'sans tâche';
            $body = $entry->isPaused()
                ? 'En pause depuis '.$entry->paused_at->setTimezone(config('app.timezone'))->format('d/m à H:i').' ('.$what.').'
                : 'Il tourne depuis '.$entry->started_at->setTimezone(config('app.timezone'))->format('d/m à H:i').' ('.$what.').';
            $sent += (int) (bool) $this->notifier->notify('timer', 'timer:'.$entry->id, 'Chrono oublié ?', $body, '/');
        }

        return $sent;
    }

    /** Idée déposée par Claude ou un agent (0.8.12) ; celles de Gérald ne sont pas notifiées. */
    public function request(FeatureRequest $request): void
    {
        $this->notifier->notify('request', 'request:'.$request->id, 'Idée de '.($request->author ?: 'Claude'), $request->title,
            $request->url());
    }

    public function report(AgentReport $report): void
    {
        $this->notifier->notify('report', 'report:'.$report->id, 'Compte rendu : '.$report->agent, $report->title,
            AgentReportResource::getUrl(panel: 'app'));
    }
}
