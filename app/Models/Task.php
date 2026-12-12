<?php

namespace App\Models;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tâche (champs repris de la base Notion « Tâches »). Passer à « Terminé » pose closed_at (fin du lead time) ; en
 * sortir l'efface. created_at peut être une date ancienne (reprise Notion : le lead time part du bon jour).
 */
class Task extends Model
{
    protected $fillable = [
        'name', 'client_id', 'state', 'track', 'due_on', 'due_time', 'planned_time',
        'when_id', 'type_id', 'action_id', 'channel_id', 'summary',
    ];

    protected $attributes = [
        'state' => 'not_started',
        'track' => 'inbox',
    ];

    protected function casts(): array
    {
        return [
            'state' => TaskState::class,
            'track' => TaskTrack::class,
            'due_on' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Task $task) {
            if ($task->isDirty('state')) {
                $task->closed_at = $task->state === TaskState::Done ? ($task->closed_at ?? now()) : null;
            }
        });
    }

    /** Valeurs pour le formulaire (dates en AAAA-MM-JJ, sans décalage horaire). */
    public function formData(): array
    {
        return [
            ...$this->only(['name', 'client_id', 'due_time', 'planned_time', 'when_id', 'type_id', 'action_id', 'channel_id', 'summary']),
            'state' => $this->state->value,
            'track' => $this->track->value,
            'due_on' => $this->due_on?->toDateString(),
        ];
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** Touch time : somme des saisies terminées (time_entries_sum_minutes si chargé par withSum). */
    public function touchMinutes(): int
    {
        return (int) ($this->time_entries_sum_minutes ?? $this->timeEntries()->sum('minutes'));
    }

    /** Lead time : de la création à la clôture (ou à maintenant pour une tâche ouverte), en minutes. */
    public function leadMinutes(): ?int
    {
        if (! $this->created_at) {
            return null;
        }

        return (int) $this->created_at->diffInMinutes($this->closed_at ?? now(), true);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function when(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'when_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'type_id');
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'action_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'channel_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('state', TaskState::open());
    }

    /** Échéance passée (avant aujourd'hui) d'une tâche encore à faire. */
    public function isLate(): bool
    {
        return $this->state->isOpen() && $this->due_on !== null && $this->due_on->lt(CarbonImmutable::today());
    }

    /** « lun. 15/12 à 9 h 30 », « aujourd'hui », etc. */
    public function dueLabel(): ?string
    {
        if ($this->due_on === null) {
            return null;
        }

        $today = CarbonImmutable::today();
        $day = match (true) {
            $this->due_on->equalTo($today) => 'aujourd\'hui',
            $this->due_on->equalTo($today->addDay()) => 'demain',
            $this->due_on->equalTo($today->subDay()) => 'hier',
            default => $this->due_on->translatedFormat('D j/m'.($this->due_on->year !== $today->year ? '/Y' : '')),
        };

        return $day.($this->due_time ? ' à '.self::hour($this->due_time) : '');
    }

    /** « 09:30:00 » → « 9 h 30 ». */
    public static function hour(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h.' h'.($m ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }
}
