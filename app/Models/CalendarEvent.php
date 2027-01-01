<?php

namespace App\Models;

use App\Services\Commitments\Capacity;
use App\Services\Commitments\CommitmentPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rendez-vous de Google Agenda (agenda principal du compte connecté), copié par App\Services\Calendar\CalendarSync
 * pour la fenêtre CalendarSync::window(). Heures en heure de Paris. task_id = créneau d'une tâche de GAP.
 */
class CalendarEvent extends Model
{
    protected $fillable = ['google_id', 'summary', 'location', 'starts_at', 'ends_at', 'all_day', 'html_link', 'task_id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'all_day' => 'boolean',
        ];
    }

    /** Engagements (0.12.0) : les rendez-vous réduisent la capacité du jour. */
    protected static function booted(): void
    {
        static::saved(fn () => CommitmentPlanner::forget());
        static::deleted(fn () => CommitmentPlanner::forget());
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** Journée(s) entière(s) d'absence de Gérald (0.15.1) : aucun temps disponible pour les engagements. */
    public function isAbsence(): bool
    {
        return $this->all_day && $this->task_id === null && Capacity::isAbsence($this->summary);
    }

    /**
     * Minutes occupées de [du, au[, chevauchements comptés une fois : même calcul pour les engagements et les Statistiques.
     *
     * @param  iterable<self>  $events  rendez-vous à heure fixe, triés par début
     */
    public static function busyMinutes(iterable $events, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $total = 0;
        $end = $from->getTimestamp();
        $limit = $to->getTimestamp();
        foreach ($events as $event) {
            $start = max($end, $event->starts_at->getTimestamp());
            $stop = min($limit, $event->ends_at->getTimestamp());
            if ($stop > $start) {
                $total += $stop - $start;
                $end = $stop;
            }
        }

        return intdiv($total, 60);
    }

    /** « 09:30 – 10:30 », ou « Journée ». */
    public function timeLabel(): string
    {
        return $this->all_day ? 'Journée' : $this->starts_at->format('H:i').' – '.$this->ends_at->format('H:i');
    }
}
