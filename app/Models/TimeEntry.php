<?php

namespace App\Models;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Services\Commitments\CommitmentPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saisie de temps (touch time) : chrono (source « chrono », ended_at null tant qu'il est ouvert) ou saisie à la main
 * (« manual »). Le client suit celui de la tâche (posé à l'enregistrement) ; une saisie sans tâche garde son client.
 * Chrono en pause (0.8.0) : `paused_at` = début de la pause en cours ; `paused_seconds` = pauses terminées, retirées
 * de la durée. Plusieurs chronos peuvent être ouverts en même temps.
 */
class TimeEntry extends Model
{
    public const SOURCES = ['chrono' => 'Chrono', 'manual' => 'À la main'];

    protected $fillable = ['task_id', 'client_id', 'started_at', 'ended_at', 'minutes', 'billable', 'source', 'note', 'paused_at', 'paused_seconds'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'paused_at' => 'immutable_datetime',
            'paused_seconds' => 'integer',
            'minutes' => 'integer',
            'billable' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TimeEntry $entry) {
            if ($entry->task_id && $entry->isDirty('task_id')) {
                $entry->client_id = Task::query()->whereKey($entry->task_id)->value('client_id');
            }
        });
        // Engagements (0.12.0) : le temps saisi change le reste à faire.
        static::saved(fn () => CommitmentPlanner::forget());
        static::deleted(fn () => CommitmentPlanner::forget());
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Chronos ouverts : en marche ou en pause. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('ended_at')->where('source', 'chrono');
    }

    public function scopeFinished(Builder $query): Builder
    {
        return $query->whereNotNull('minutes');
    }

    /** Saisies qui commencent dans la période [du, au[. */
    public function scopeBetween(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query->where('started_at', '>=', $from)->where('started_at', '<', $to);
    }

    /** Chrono ouvert (en marche ou en pause). */
    public function isRunning(): bool
    {
        return $this->source === 'chrono' && $this->ended_at === null;
    }

    public function isPaused(): bool
    {
        return $this->isRunning() && $this->paused_at !== null;
    }

    /** Secondes de travail d'un chrono : du début à la fin (ou à la pause en cours, ou à maintenant), pauses retirées. */
    public function activeSeconds(?CarbonImmutable $now = null): int
    {
        $end = $this->ended_at ?? $this->paused_at ?? $now ?? CarbonImmutable::now();

        return max(0, (int) $this->started_at->diffInSeconds($end, true) - (int) $this->paused_seconds);
    }

    /** Minutes de travail d'un chrono ouvert (pauses retirées). */
    public function elapsedMinutes(?CarbonImmutable $now = null): int
    {
        return intdiv($this->activeSeconds($now), 60);
    }

    /**
     * Chrono oublié : en marche depuis plus de gap.timer.forgotten_hours heures de travail (4 par défaut), ou ouvert
     * (même en pause) depuis un autre jour.
     */
    public function isForgotten(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->isRunning() && ((! $this->isPaused() && $this->elapsedMinutes($now) >= config('gap.timer.forgotten_hours', 4) * 60)
            || ! $this->started_at->timezone(config('app.timezone'))->isSameDay($now->timezone(config('app.timezone'))));
    }

    /**
     * Hors prévu (0.16.6, règle commune à la Semaine et aux Statistiques depuis la 0.17.0) : temps saisi sans tâche, ou
     * sur une tâche qui n'est pas affichée ce jour-là dans la Semaine (En production, non archivée, prévue ce jour).
     */
    public function isOutsidePlan(): bool
    {
        $task = $this->task;

        return ! $task || $task->track !== TaskTrack::InProduction || $task->state === TaskState::Archived
            || $task->due_on?->toDateString() !== $this->started_at->toDateString();
    }

    /** « Tâche · Client » ou « Client » pour une saisie sans tâche. */
    public function label(): string
    {
        return $this->task
            ? $this->task->name.($this->client ? ' · '.$this->client->name : '')
            : ($this->client?->name ?? 'Sans client');
    }
}
