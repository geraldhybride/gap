<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Agent de GAP (0.6.0) = une tâche planifiée de claude.ai, lancée par son déclencheur API
 * (App\Services\Agents\RoutineTrigger). Jeton (sk-ant-oat01-…) chiffré par APP_KEY, jamais réaffiché.
 * Programmation : jours ISO (1 = lundi … 7 = dimanche) + heure HH:MM, heure de Paris ; next_run_at tenu par
 * nextRunAfter(), lu par « agents:lancer » chaque minute.
 */
class Agent extends Model
{
    public const DAYS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    protected $fillable = ['name', 'role', 'client_id', 'trigger_id', 'token', 'default_text', 'schedule_days', 'schedule_time', 'enabled'];

    protected $hidden = ['token'];

    protected $attributes = ['enabled' => true];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'schedule_days' => 'array',
            'enabled' => 'boolean',
            'next_run_at' => 'immutable_datetime',
            'last_run_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // La prochaine échéance suit la programmation à chaque enregistrement.
        static::saving(function (Agent $agent) {
            $days = array_values(array_unique(array_filter(array_map('intval', $agent->schedule_days ?? []), fn (int $d) => $d >= 1 && $d <= 7)));
            sort($days);
            $agent->schedule_days = $days ?: null;
            if ($agent->isDirty(['schedule_days', 'schedule_time', 'enabled']) || ! $agent->exists) {
                $agent->next_run_at = $agent->nextRunAfter(CarbonImmutable::now());
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }

    public function lastRun(): HasOne
    {
        return $this->hasOne(AgentRun::class)->latestOfMany();
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AgentReport::class);
    }

    public function isScheduled(): bool
    {
        return $this->enabled && ! empty($this->schedule_days) && self::validTime($this->schedule_time);
    }

    public static function validTime(?string $time): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time);
    }

    /** Prochain lancement programmé strictement après $after (null si pas de programmation). */
    public function nextRunAfter(CarbonImmutable $after): ?CarbonImmutable
    {
        if (! $this->isScheduled()) {
            return null;
        }
        $local = $after->setTimezone(config('app.timezone'));
        [$h, $m] = array_map('intval', explode(':', $this->schedule_time));
        for ($i = 0; $i <= 7; $i++) {
            $day = $local->startOfDay()->addDays($i);
            $candidate = $day->setTime($h, $m);
            if (in_array($day->isoWeekday(), $this->schedule_days, true) && $candidate->greaterThan($local)) {
                return $candidate;
            }
        }

        return null;
    }

    /** « Lundi, mercredi à 08:00 », « Tous les jours à 07:30 », ou null. */
    public function scheduleLabel(): ?string
    {
        if (empty($this->schedule_days) || ! self::validTime($this->schedule_time)) {
            return null;
        }
        $days = $this->schedule_days;
        $label = match (true) {
            count($days) === 7 => 'Tous les jours',
            $days === [1, 2, 3, 4, 5] => 'Du lundi au vendredi',
            default => ucfirst(mb_strtolower(implode(', ', array_map(fn (int $d) => self::DAYS[$d], $days)))),
        };

        return $label.' à '.$this->schedule_time;
    }
}
