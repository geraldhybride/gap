<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\TaskState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Validation\ValidationException;

/**
 * Projet d'un client (0.13.0) : regroupe des tâches et des notes de CE client. Créé à la main ; bon de commande
 * facultatif. ends_on = fin prévue, repère interne (les dates promises au client restent sur les tâches). Terminer un
 * projet ne touche pas à ses tâches ; le supprimer détache ses tâches et ses notes.
 */
class Project extends Model
{
    protected $fillable = ['name', 'client_id', 'objective_id', 'hm_order_id', 'status', 'starts_on', 'ends_on', 'description'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Project $project) {
            if ($project->exists && $project->isDirty('client_id') && $project->hasLinks()) {
                throw ValidationException::withMessages(['client_id' => 'Le client ne peut plus changer : des tâches ou des notes sont liées au projet.']);
            }
            // Bon de commande : seulement un de ceux du client.
            if ($project->hm_order_id && $project->isDirty(['client_id', 'hm_order_id'])) {
                $hmClientId = Client::query()->whereKey($project->client_id)->value('hm_client_id');
                if (! $hmClientId || HmOrder::query()->whereKey($project->hm_order_id)->value('hm_client_id') !== (int) $hmClientId) {
                    $project->hm_order_id = null;
                }
            }
        });

        // Un par un : chaque document efface son fichier (0.14.0).
        static::deleting(fn (Project $project) => $project->documents->each->delete());
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Objectif (0.16.0), facultatif : toutes les tâches du projet le suivent. */
    public function objective(): BelongsTo
    {
        return $this->belongsTo(Objective::class);
    }

    public function hmOrder(): BelongsTo
    {
        return $this->belongsTo(HmOrder::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function openTasks(): HasMany
    {
        return $this->tasks()->whereIn('state', TaskState::open());
    }

    public function doneTasks(): HasMany
    {
        return $this->tasks()->whereNotIn('state', TaskState::open());
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ClientNote::class);
    }

    /** Liens et documents ajoutés directement au projet (0.14.0), le plus récent d'abord. */
    public function documents(): HasMany
    {
        return $this->hasMany(ProjectDocument::class)->latest()->latest('id');
    }

    /** Saisies de temps des tâches du projet. */
    public function timeEntries(): HasManyThrough
    {
        return $this->hasManyThrough(TimeEntry::class, Task::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ProjectStatus::open());
    }

    /** Chiffres de l'avancement : tasks_count, done_tasks_count, notes_count, tasks_sum_planned_minutes, time_entries_sum_minutes. */
    public function scopeWithProgress(Builder $query): Builder
    {
        return $query->withCount(['tasks', 'doneTasks', 'notes'])->withSum('tasks', 'planned_minutes')->withSum('timeEntries', 'minutes');
    }

    /** « 1 / 3 (33 %) », ou null sans tâche (après withProgress()). */
    public function progressLabel(): ?string
    {
        return $this->tasks_count
            ? $this->done_tasks_count.' / '.$this->tasks_count.' ('.round(100 * $this->done_tasks_count / $this->tasks_count).' %)' : null;
    }

    /** Des tâches ou des notes sont liées : le client ne change plus. */
    public function hasLinks(): bool
    {
        return $this->tasks()->exists() || $this->notes()->exists();
    }

    /** Dernière activité (0.17.1, même règle que Objective) : temps saisi, tâche créée ou terminée ; à défaut, création. */
    public function lastActivity(): CarbonImmutable
    {
        return collect([$this->created_at, $this->timeEntries()->max('started_at'), $this->tasks()->max('created_at'), $this->tasks()->max('closed_at')])
            ->filter()->map(fn ($date) => CarbonImmutable::parse($date))->max();
    }

    /** En cours, sans activité depuis Objective::IDLE_DAYS jours. */
    public function isIdle(): bool
    {
        return $this->status === ProjectStatus::Active && $this->lastActivity()->lt(today()->subDays(Objective::IDLE_DAYS));
    }

    /** Fin prévue passée d'un projet encore ouvert. */
    public function isLate(): bool
    {
        return $this->status->isOpen() && $this->ends_on !== null && $this->ends_on->lt(today());
    }

    /** Avertissement avant de terminer un projet qui a des tâches ouvertes (null : aucune). */
    public function openTasksWarning(): ?string
    {
        $count = $this->exists ? $this->openTasks()->count() : 0;

        return match (true) {
            $count === 0 => null,
            $count === 1 => '1 tâche est encore ouverte : elle restera telle quelle, rattachée au projet.',
            default => $count.' tâches sont encore ouvertes : elles resteront telles quelles, rattachées au projet.',
        };
    }

    /**
     * Projets proposés pour une tâche ou une note : ceux du client encore ouverts, plus celui déjà lié.
     *
     * @return array<int, string>
     */
    public static function choices(mixed $clientId, mixed $current = null): array
    {
        if (blank($clientId)) {
            return [];
        }

        return self::query()->where('client_id', $clientId)
            ->where(fn (Builder $query) => $query->whereIn('status', ProjectStatus::open())->orWhere('id', filled($current) ? (int) $current : 0))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (Project $p) => [$p->id => $p->name.($p->status->isOpen() ? '' : ' (terminé)')])->all();
    }

    /** Vrai si le projet est bien un projet de ce client. */
    public static function belongsToClient(mixed $projectId, mixed $clientId): bool
    {
        return filled($projectId) && filled($clientId)
            && self::query()->whereKey($projectId)->where('client_id', $clientId)->exists();
    }
}
