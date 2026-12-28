<?php

namespace App\Services\Stats;

use App\Models\CalendarEvent;
use App\Services\Commitments\Capacity;
use App\Support\FrenchHolidays;
use App\Support\WeekDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Agenda (0.17.2) : heures de rendez-vous de Google Agenda, hors créneaux de tâches et journées entières.
 * Deux rendez-vous qui se chevauchent ne comptent qu'une fois. Part de la journée : rapportée aux jours ouvrés (mêmes
 * jours que la Semaine, sans les fériés ni les absences) × heures de travail de Réglages › Tâches.
 */
class AgendaStats extends Report
{
    public const TOP = 10;

    public function since(): ?CarbonImmutable
    {
        return self::day(CalendarEvent::query()->whereNull('task_id')->min('starts_at'));
    }

    /** Rendez-vous qui touchent [du, au[, absences comprises. */
    private function events(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return CalendarEvent::query()->whereNull('task_id')->where('starts_at', '<', $to)->where('ends_at', '>', $from)->orderBy('starts_at')->get();
    }

    private function eventsNow(): Collection
    {
        return once(fn () => $this->events($this->period->from, $this->period->to));
    }

    /** Minutes occupées de [du, au[, chevauchements comptés une fois. */
    private static function busy(Collection $events, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $total = 0;
        $end = $from->getTimestamp();
        foreach ($events->where('all_day', false)->sortBy('starts_at') as $event) {
            $start = max($end, $event->starts_at->getTimestamp());
            $stop = min($to->getTimestamp(), $event->ends_at->getTimestamp());
            if ($stop > $start) {
                $total += $stop - $start;
                $end = $stop;
            }
        }

        return intdiv($total, 60);
    }

    /** @return array{days: int, absent: int} jours ouvrés travaillés, et jours ouvrés d'absence */
    private static function workdays(Collection $events, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $absences = $events->filter(fn (CalendarEvent $e) => $e->isAbsence());
        $offsets = WeekDays::offsets();
        $days = $absent = 0;
        for ($day = $from; $day->lessThan($to); $day = $day->addDay()) {
            if (! in_array($day->dayOfWeekIso - 1, $offsets, true) || FrenchHolidays::isHoliday($day)) {
                continue;
            }
            $absences->contains(fn (CalendarEvent $e) => $e->starts_at->lessThan($day->addDay()) && $e->ends_at->greaterThan($day)) ? $absent++ : $days++;
        }

        return ['days' => $days, 'absent' => $absent];
    }

    private static function reserved(Collection $events): Collection
    {
        return $events->filter(fn (CalendarEvent $e) => Capacity::isReservedMeeting($e->summary));
    }

    private static function share(int $minutes, int $days): ?float
    {
        return $days ? $minutes / ($days * Capacity::settings()['hours_per_day'] * 60) : null;
    }

    public function kpis(): array
    {
        // Jusqu'à la fin d'aujourd'hui, et autant de jours de la période précédente.
        $from = $this->period->from;
        $until = $this->period->elapsedTo()->max($from);
        $beforeFrom = $this->period->previousFrom;
        $beforeUntil = $this->period->isCurrent() ? $beforeFrom->addDays((int) $from->diffInDays($until))->min($from) : $from;
        $events = $this->eventsNow();
        $before = $this->events($beforeFrom, $beforeUntil);

        $minutes = self::busy($events, $from, $until);
        $beforeMinutes = self::busy($before, $beforeFrom, $beforeUntil);
        $work = self::workdays($events, $from, $until);
        $share = self::share($minutes, $work['days']);
        $count = $events->where('all_day', false)->filter(fn (CalendarEvent $e) => $e->starts_at->lessThan($until))->count();
        $coming = self::busy($events, $until, $this->period->to);
        $reserved = self::busy(self::reserved($events), $from, $until);

        return [
            self::kpi('Temps en rendez-vous', self::minutes($minutes), $coming ? 'Et '.self::minutes($coming).' à venir' : self::plural($count, 'rendez-vous', 'rendez-vous'),
                $this->delta($minutes, $beforeMinutes, self::minutes(...))),
            self::kpi('Part de la journée', self::percent($share), self::plural($work['days'], 'jour ouvré', 'jours ouvrés'),
                $this->delta($share, self::share($beforeMinutes, self::workdays($before, $beforeFrom, $beforeUntil)['days']), self::points(...)),
                help: 'Temps en rendez-vous ÷ heures de travail des jours ouvrés (Réglages › Tâches), sans les fériés ni les absences.'),
            self::kpi('Moyenne par jour ouvré', $work['days'] ? self::minutes($minutes / $work['days']) : '—'),
            self::kpi('Réunions de production', self::minutes($reserved), 'Comprises dans le temps réservé'),
            self::kpi('Jours d\'absence', (string) $work['absent'], 'Jours ouvrés'),
        ];
    }

    public function blocks(): array
    {
        $events = $this->eventsNow();
        $rows = array_map(function (array $b) use ($events) {
            $all = self::busy($events, $b['from'], $b['to']);
            $reserved = min($all, self::busy(self::reserved($events), $b['from'], $b['to']));

            return ['label' => $b['label'], 'bars' => [[[1, $all - $reserved], [0, $reserved]]], 'text' => $all ? self::minutes($all) : ''];
        }, $this->period->buckets());

        return [
            self::bars('Rendez-vous, '.$this->period->bucketTitle(), [[1, 'Rendez-vous'], [0, 'Réunions de production']], $rows, 'Rendez-vous à venir compris.'),
            self::table('Rendez-vous les plus longs, par titre', [['Titre'], ['Nombre', true], ['Temps', true]],
                $events->where('all_day', false)->groupBy(fn (CalendarEvent $e) => trim((string) $e->summary) ?: 'Sans titre')
                    ->map(fn (Collection $group, string $title) => ['title' => $title, 'count' => $group->count(), 'minutes' => self::busy($group, $this->period->from, $this->period->to)])
                    ->sortBy([['minutes', 'desc'], ['title', 'asc']])->take(self::TOP)
                    ->map(fn (array $r) => [$r['title'], (string) $r['count'], self::minutes($r['minutes'])])->values()->all()),
        ];
    }
}
