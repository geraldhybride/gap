<?php

namespace App\Services\Stats;

use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Objective;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Projets et objectifs (0.17.1) : situation d'aujourd'hui (avancement, temps passé et prévu, sans
 * activité depuis Objective::IDLE_DAYS jours) et temps saisi pendant la période.
 */
class ProjectStats extends Report
{
    public const COMPARES = false;

    /** Situation d'aujourd'hui : pas de « période incomplète ». */
    public function notice(): ?string
    {
        return $this->since() ? null : 'Aucun projet ni objectif pour l\'instant.';
    }

    public function since(): ?CarbonImmutable
    {
        return self::day(Project::query()->min('created_at'), Objective::query()->min('created_at'));
    }

    /** Projets ouverts, et projets fermés qui ont eu du temps saisi dans la période. */
    private function projects(): Collection
    {
        return once(fn () => Project::query()->with('client')->withProgress()->orderBy('name')->get()
            ->filter(fn (Project $p) => $p->status->isOpen() || $this->minutesOf($p) > 0)->values());
    }

    private function objectives(): Collection
    {
        return once(fn () => Objective::query()->orderBy('name')->get()
            ->filter(fn (Objective $o) => $o->status->isOpen() || $this->objectiveMinutes($o) > 0)->values());
    }

    /** @return Collection<int, int> tâche => minutes saisies dans la période */
    private function minutesByTask(): Collection
    {
        return once(fn () => TimeEntry::query()->finished()->between($this->period->from, $this->period->to)->whereNotNull('task_id')
            ->get(['task_id', 'minutes'])->groupBy('task_id')->map(fn (Collection $e) => (int) $e->sum('minutes')));
    }

    /** @return Collection<int, int> projet => minutes saisies dans la période */
    private function minutesByProject(): Collection
    {
        return once(fn () => Task::query()->whereIn('id', $this->minutesByTask()->keys())->whereNotNull('project_id')->get(['id', 'project_id'])
            ->groupBy('project_id')->map(fn (Collection $tasks) => (int) $tasks->sum(fn (Task $t) => $this->minutesByTask()[$t->id])));
    }

    private function minutesOf(Project $project): int
    {
        return $this->minutesByProject()->get($project->id, 0);
    }

    private function objectiveMinutes(Objective $objective): int
    {
        return (int) $objective->allTasks()->whereIn('tasks.id', $this->minutesByTask()->keys())->pluck('tasks.id')
            ->sum(fn (int $id) => $this->minutesByTask()[$id]);
    }

    private function idle(): int
    {
        return $this->projects()->filter(fn (Project $p) => $p->isIdle())->count() + $this->objectives()->filter(fn (Objective $o) => $o->isIdle())->count();
    }

    public function kpis(): array
    {
        $open = $this->projects()->filter(fn (Project $p) => $p->status->isOpen());
        $openObjectives = $this->objectives()->filter(fn (Objective $o) => $o->status->isOpen());
        $late = $open->filter(fn (Project $p) => $p->isLate())->count() + $openObjectives->filter(fn (Objective $o) => $o->isLate())->count();
        $minutes = (int) $this->minutesByProject()->sum();
        $total = (int) TimeEntry::query()->finished()->between($this->period->from, $this->period->to)->sum('minutes');
        $idle = $this->idle();

        return [
            self::kpi('Projets ouverts', (string) $open->count(), 'Aujourd\'hui', url: ProjectResource::getUrl()),
            self::kpi('Objectifs ouverts', (string) $openObjectives->count(), 'Aujourd\'hui', url: ObjectiveResource::getUrl()),
            self::kpi('Temps sur les projets', self::minutes($minutes), $total ? self::percent($minutes / $total).' du temps saisi' : null),
            self::kpi('Date dépassée', (string) $late, 'Fin prévue ou date visée passée', alert: $late > 0),
            self::kpi('Sans activité', (string) $idle, 'Depuis '.Objective::IDLE_DAYS.' jours, parmi ceux en cours', alert: $idle > 0),
        ];
    }

    private static function spent(int $spent, int $planned): array
    {
        return ['text' => self::minutes($spent).($planned ? ' / '.self::minutes($planned) : ''), 'bad' => $planned > 0 && $spent > $planned];
    }

    public function blocks(): array
    {
        $last = fn (Project|Objective $r) => ['text' => $r->lastActivity()->format('d/m/Y'), 'bad' => $r->isIdle()];
        $columns = fn (string $first, string $end) => [[$first], ['Statut'], ['Avancement', true], ['Sur la période', true], ['Passé / prévu', true], [$end, true], ['Dernière activité', true]];

        return [
            self::table('Projets', $columns('Projet', 'Fin prévue'), $this->projects()->map(fn (Project $p) => [
                ['text' => $p->name.' ('.$p->client->name.')', 'url' => ProjectResource::getUrl('view', ['record' => $p])], $p->status->getLabel(), $p->progressLabel() ?? '—',
                self::minutes($this->minutesOf($p)), self::spent((int) $p->time_entries_sum_minutes, (int) $p->tasks_sum_planned_minutes),
                ['text' => $p->ends_on?->format('d/m/Y') ?? '—', 'bad' => $p->isLate()], $last($p),
            ])->all(), 'Situation d\'aujourd\'hui ; seule la colonne « Sur la période » suit les dates choisies.', 'Aucun projet ouvert.', true),
            self::table('Objectifs', $columns('Objectif', 'Date visée'), $this->objectives()->map(fn (Objective $o) => [
                ['text' => $o->name, 'url' => ObjectiveResource::getUrl('view', ['record' => $o])], $o->status->getLabel(), $o->progressLabel() ?? '—',
                self::minutes($this->objectiveMinutes($o)), self::spent($o->figures()['spent'], $o->figures()['planned']),
                ['text' => $o->target_on?->format('d/m/Y') ?? '—', 'bad' => $o->isLate()], $last($o),
            ])->all(), 'Une tâche suit l\'objectif de son projet : son temps compte alors dans les deux tableaux.', 'Aucun objectif ouvert.', true),
        ];
    }
}
