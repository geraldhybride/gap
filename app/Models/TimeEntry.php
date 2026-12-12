<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saisie de temps (touch time) : chrono (source « chrono », ended_at null tant qu'il tourne) ou saisie à la main
 * (« manual »). Le client suit celui de la tâche (posé à l'enregistrement) ; une saisie sans tâche garde son client.
 */
class TimeEntry extends Model
{
    public const SOURCES = ['chrono' => 'Chrono', 'manual' => 'À la main'];

    protected $fillable = ['task_id', 'client_id', 'started_at', 'ended_at', 'minutes', 'billable', 'source', 'note'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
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
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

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

    public function isRunning(): bool
    {
        return $this->source === 'chrono' && $this->ended_at === null;
    }

    /** Minutes écoulées d'un chrono en cours. */
    public function elapsedMinutes(?CarbonImmutable $now = null): int
    {
        return (int) $this->started_at->diffInMinutes($now ?? CarbonImmutable::now(), true);
    }

    /** Chrono oublié : tourne depuis plus de gap.timer.forgotten_hours heures, ou a commencé un autre jour. */
    public function isForgotten(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->isRunning() && ($this->elapsedMinutes($now) >= config('gap.timer.forgotten_hours', 4) * 60
            || ! $this->started_at->timezone(config('app.timezone'))->isSameDay($now->timezone(config('app.timezone'))));
    }

    /** « Tâche · Client » ou « Client » pour une saisie sans tâche. */
    public function label(): string
    {
        return $this->task
            ? $this->task->name.($this->client ? ' · '.$this->client->name : '')
            : ($this->client?->name ?? 'Sans client');
    }
}
