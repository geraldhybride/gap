<?php

namespace App\Models;

use App\Enums\ObjectiveStatus;
use App\Enums\TaskState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Objectif (0.16.0) : un cap que Gérald se fixe (« Migration serveur »), sans client. Il regroupe des projets et des
 * tâches de n'importe quels clients. Une tâche suit l'objectif de son projet ; le sien (tasks.objective_id) ne compte que
 * si son projet n'en a pas (Task::scopeForObjective). target_on = date visée, repère sans effet sur les engagements ni
 * sur le temps disponible.
 */
class Objective extends Model
{
    public const IDLE_DAYS = 14;

    protected $fillable = ['name', 'outcome', 'status', 'target_on', 'description'];

    protected $attributes = ['status' => 'active'];

    /** @var array{total: int, done: int, planned: int, spent: int}|null */
    private ?array $figures = null;

    protected function casts(): array
    {
        return ['status' => ObjectiveStatus::class, 'target_on' => 'immutable_date'];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** Toutes les tâches de l'objectif : celles de ses projets et celles rattachées directement. */
    public function allTasks(): Builder
    {
        return Task::query()->forObjective($this->id);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ObjectiveStatus::open());
    }

    /**
     * Avancement, calculé une fois par objet : tâches, terminées, minutes prévues et passées.
     *
     * @return array{total: int, done: int, planned: int, spent: int}
     */
    public function figures(): array
    {
        if ($this->figures === null) {
            $tasks = $this->allTasks()->withSum('timeEntries', 'minutes')->get(['id', 'state', 'planned_minutes']);
            $this->figures = [
                'total' => $tasks->count(),
                'done' => $tasks->reject(fn (Task $t) => $t->state->isOpen())->count(),
                'planned' => (int) $tasks->sum('planned_minutes'),
                'spent' => (int) $tasks->sum('time_entries_sum_minutes'),
            ];
        }

        return $this->figures;
    }

    /** « 1 / 3 (33 %) », ou null sans tâche. */
    public function progressLabel(): ?string
    {
        ['total' => $total, 'done' => $done] = $this->figures();

        return $total ? $done.' / '.$total.' ('.round(100 * $done / $total).' %)' : null;
    }

    /** Minutes saisies cette semaine sur ses tâches. */
    public function weekMinutes(): int
    {
        $monday = CarbonImmutable::today()->startOfWeek();

        return (int) $this->timeEntries()->finished()->between($monday, $monday->addWeek())->sum('minutes');
    }

    /** Dernière activité : temps saisi, tâche créée ou terminée ; à défaut, création de l'objectif. */
    public function lastActivity(): CarbonImmutable
    {
        $dates = [$this->created_at, $this->timeEntries()->max('started_at'), $this->allTasks()->max('created_at'), $this->allTasks()->max('closed_at')];

        return collect($dates)->filter()->map(fn ($date) => CarbonImmutable::parse($date))->max();
    }

    /** En cours, sans activité depuis IDLE_DAYS jours. */
    public function isIdle(): bool
    {
        return $this->status === ObjectiveStatus::Active && $this->lastActivity()->lt(today()->subDays(self::IDLE_DAYS));
    }

    private function timeEntries(): Builder
    {
        return TimeEntry::query()->whereIn('task_id', $this->allTasks()->select('tasks.id'));
    }

    /** Date visée passée d'un objectif encore ouvert. */
    public function isLate(): bool
    {
        return $this->status->isOpen() && $this->target_on !== null && $this->target_on->lt(today());
    }

    /** Avertissement avant de déclarer l'objectif atteint avec des tâches ouvertes (null : aucune). */
    public function openTasksWarning(): ?string
    {
        $count = $this->exists ? $this->allTasks()->whereIn('state', TaskState::open())->count() : 0;

        return match (true) {
            $count === 0 => null,
            $count === 1 => '1 tâche est encore ouverte : elle restera telle quelle, rattachée à l\'objectif.',
            default => $count.' tâches sont encore ouvertes : elles resteront telles quelles, rattachées à l\'objectif.',
        };
    }

    /**
     * Objectifs proposés pour un projet ou une tâche : les ouverts, plus celui déjà lié.
     *
     * @return array<int, string>
     */
    public static function choices(mixed $current = null): array
    {
        return self::query()
            ->where(fn (Builder $query) => $query->whereIn('status', ObjectiveStatus::open())->orWhere('id', filled($current) ? (int) $current : 0))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (Objective $o) => [$o->id => $o->name.($o->status->isOpen() ? '' : ' ('.mb_strtolower($o->status->getLabel()).')')])->all();
    }
}
