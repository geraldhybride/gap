<?php

namespace App\Services\Push;

use App\Enums\CommitmentLevel;
use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Models\AgentReport;
use App\Models\FeatureRequest;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Commitments\CommitmentPlanner;
use App\Support\Duration;
use Carbon\CarbonImmutable;

/**
 * Rappels de GAP (0.7.0), vus par « notifications:envoyer » toutes les 5 minutes :
 * - due : tâche ouverte à heure fixe aujourd'hui, qui commence dans DUE_MINUTES minutes au plus ;
 * - late : chaque matin à partir de MORNING (jusqu'à MORNING_UNTIL), s'il y a des tâches en retard ;
 * - timer : chrono oublié (TimeEntry::isForgotten), une fois par chrono ;
 * - commitments (0.12.1) : point du matin des engagements (dates promises à J-7, J-3, J-1 et le jour même, à
 *   commencer aujourd'hui au plus tard, intenables et dépassés), une fois par jour ;
 * - commitment_alert (0.12.1) : un engagement devient intenable ou dépasse sa date, une fois par engagement, niveau et
 *   date promise (un report qui le rend tenable puis intenable de nouveau alerte encore), de 7 h à 21 h.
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

        return $this->due($now) + $this->late($now) + $this->timer($now) + $this->commitments($now) + $this->commitmentAlerts($now);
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

    public const ALERT_FROM = '07:00';

    public const ALERT_UNTIL = '21:00';

    /** J-x rappelés dans le point du matin. */
    public const COUNTDOWN_DAYS = [7, 3, 1, 0];

    private function commitments(CarbonImmutable $now): int
    {
        $time = $now->format('H:i');
        if ($time < self::MORNING || $time >= self::MORNING_UNTIL || ! Notifier::isEnabled('commitments')) {
            return 0;
        }
        $plan = CommitmentPlanner::build($now->startOfDay());
        $lines = [];
        $alerts = 0;
        foreach ($plan->sorted() as $item) {
            $task = $item['task'];
            if ($item['level']->isAlert()) {
                $alerts++;
            }
            $startToday = ! $item['start_late'] && $item['latest_start']?->isSameDay($now);
            if (in_array($item['days_left'], self::COUNTDOWN_DAYS, true) || $startToday) {
                $lines[] = ($startToday && ! in_array($item['days_left'], self::COUNTDOWN_DAYS, true)
                    ? 'À commencer aujourd\'hui'
                    : CommitmentPlanner::countdown($item['days_left'])).' : '.$task->name;
            }
        }
        if ($lines === [] && $alerts === 0) {
            return 0;
        }
        $title = $alerts > 0
            ? ($alerts === 1 ? '1 engagement en alerte' : $alerts.' engagements en alerte')
            : 'Engagements du jour';
        $body = $lines === [] ? 'Intenables ou dépassés : à renégocier.' : implode(' · ', array_slice($lines, 0, 4))
            .(count($lines) > 4 ? ' · et '.(count($lines) - 4).' autre(s)' : '');

        return (int) (bool) $this->notifier->notify('commitments', 'commitments:'.$now->toDateString(), $title, $body, '/taches/engagements');
    }

    private function commitmentAlerts(CarbonImmutable $now): int
    {
        $time = $now->format('H:i');
        if ($time < self::ALERT_FROM || $time >= self::ALERT_UNTIL || ! Notifier::isEnabled('commitment_alert')) {
            return 0;
        }
        $sent = 0;
        foreach (CommitmentPlanner::build($now->startOfDay())->sorted() as $item) {
            if (! $item['level']->isAlert()) {
                continue;
            }
            $task = $item['task'];
            $promised = $task->promised_on->format('d/m');
            $body = $item['level'] === CommitmentLevel::Overdue
                ? 'Promis le '.$promised.', reste '.Duration::format($item['remaining'], '0 min').'. À livrer ou renégocier.'
                : 'Promis le '.$promised.' : il manque '.Duration::format(-$item['slack']).' de capacité. À renégocier.';
            $sent += (int) (bool) $this->notifier->notify('commitment_alert',
                'commitment_alert:'.$task->id.':'.$item['level']->value.':'.$task->promised_on->toDateString(),
                $item['level']->getLabel().' : '.$task->name, $body,
                '/taches/engagements');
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
