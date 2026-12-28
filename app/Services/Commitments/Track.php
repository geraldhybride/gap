<?php

namespace App\Services\Commitments;

use App\Enums\TaskState;
use App\Models\AppSetting;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Mesure des engagements tenus et correction des estimations (0.12.1).
 *
 * - Bilan : engagements terminés sur PERIOD_DAYS jours (tâche terminée qui avait une date promise) : tenus (terminés
 *   au plus tard à la date promise, la dernière), tenus sans report (aucun changement de date), retard moyen des
 *   autres, en jours.
 * - Estimations : sur les tâches terminées de la période qui avaient un temps prévu, temps saisi ÷ temps prévu. Avec
 *   au moins MIN_TASKS tâches, ce rapport corrige le reste à faire des engagements (temps prévu × rapport − temps
 *   saisi), si le réglage le permet. Jamais en dessous de 1 (finir plus vite ne réduit pas la prudence), jamais au-delà
 *   de MAX_FACTOR.
 */
final class Track
{
    public const PERIOD_DAYS = 180;

    public const MIN_TASKS = 5;

    public const MAX_FACTOR = 3.0;

    public const SETTING = 'commitments.calibrate';

    private static ?float $factor = null;

    public static function forget(): void
    {
        self::$factor = null;
    }

    public static function calibrationEnabled(): bool
    {
        return (bool) AppSetting::get(self::SETTING, true);
    }

    public static function setCalibration(bool $enabled): void
    {
        AppSetting::put(self::SETTING, $enabled);
        CommitmentPlanner::forget();
    }

    /** Facteur appliqué au temps prévu des engagements (1 si la correction est coupée ou les données insuffisantes). */
    public static function factor(): float
    {
        if (self::$factor !== null) {
            return self::$factor;
        }
        $ratio = self::estimates()['ratio'];

        return self::$factor = (self::calibrationEnabled() && $ratio !== null)
            ? round(min(self::MAX_FACTOR, max(1.0, $ratio)), 2)
            : 1.0;
    }

    /** @return array{tasks: int, planned: int, spent: int, ratio: ?float} */
    public static function estimates(?CarbonImmutable $today = null): array
    {
        return self::estimatesOf(self::closed($today));
    }

    /**
     * @param  Collection<int, Task>  $tasks  tâches de closedBetween()
     * @return array{tasks: int, planned: int, spent: int, ratio: ?float}
     */
    public static function estimatesOf(Collection $tasks): array
    {
        $tasks = $tasks->filter(fn (Task $t) => $t->planned_minutes > 0);
        $planned = (int) $tasks->sum('planned_minutes');
        $spent = (int) $tasks->sum('time_entries_sum_minutes');

        return [
            'tasks' => $tasks->count(),
            'planned' => $planned,
            'spent' => $spent,
            'ratio' => $tasks->count() >= self::MIN_TASKS && $planned > 0 ? $spent / $planned : null,
        ];
    }

    /** @return array{total: int, kept: int, kept_first: int, late: int, average_delay: ?float, postponements: int} */
    public static function record(?CarbonImmutable $today = null): array
    {
        return self::recordOf(self::closed($today));
    }

    /**
     * @param  Collection<int, Task>  $tasks  tâches de closedBetween()
     * @return array{total: int, kept: int, kept_first: int, late: int, average_delay: ?float, postponements: int}
     */
    public static function recordOf(Collection $tasks): array
    {
        $done = $tasks->filter(fn (Task $t) => $t->promised_on !== null);
        $late = $done->filter(fn (Task $t) => self::delay($t) > 0);
        $postponed = $done->filter(fn (Task $t) => $t->postponements > 0);

        return [
            'total' => $done->count(),
            'kept' => $done->count() - $late->count(),
            'kept_first' => $done->filter(fn (Task $t) => self::delay($t) <= 0 && $t->postponements === 0)->count(),
            'late' => $late->count(),
            'average_delay' => $late->isEmpty() ? null : round($late->avg(fn (Task $t) => self::delay($t)), 1),
            'postponements' => (int) $postponed->sum('postponements'),
        ];
    }

    /** Jours de retard à la livraison (négatif ou nul = tenu). */
    public static function delay(Task $task): int
    {
        return (int) $task->promised_on->diffInDays($task->closed_at->setTimezone(config('app.timezone'))->startOfDay(), false);
    }

    /** @return Collection<int, Task> */
    private static function closed(?CarbonImmutable $today): Collection
    {
        return self::closedBetween(($today ?? CarbonImmutable::today())->subDays(self::PERIOD_DAYS));
    }

    /**
     * Tâches terminées de [du, au[, avec leur temps saisi et leurs reports (0.17.0 : aussi pour les Statistiques).
     *
     * @return Collection<int, Task>
     */
    public static function closedBetween(CarbonImmutable $from, ?CarbonImmutable $to = null): Collection
    {
        return Task::query()->with('client')->where('state', TaskState::Done)->whereNotNull('closed_at')
            ->where('closed_at', '>=', $from)->when($to, fn ($q) => $q->where('closed_at', '<', $to))
            ->withSum('timeEntries', 'minutes')
            ->withCount(['commitmentChanges as postponements' => fn ($q) => $q->whereNotNull('old_promised_on')->whereNotNull('new_promised_on')])
            ->get();
    }
}
