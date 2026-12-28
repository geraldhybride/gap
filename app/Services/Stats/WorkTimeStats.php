<?php

namespace App\Services\Stats;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\TimeReport;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Commitments\Track;
use App\Services\Time\TimeStats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Temps (0.17.0) : prévu au planning et saisi, part facturable, part hors prévu (même règle que la vue
 * Semaine : TimeEntry::isOutsidePlan()), justesse des estimations, répartition par client. Totaux calculés par
 * TimeStats, comme Temps › Totaux.
 */
class WorkTimeStats extends Report
{
    public function since(): ?CarbonImmutable
    {
        return self::day(TimeEntry::query()->finished()->min('started_at'));
    }

    private function now(): TimeStats
    {
        return once(fn () => new TimeStats($this->period->from, $this->period->to));
    }

    private function before(): TimeStats
    {
        return once(fn () => new TimeStats($this->period->previousFrom, $this->period->previousTo));
    }

    /** Tâches du planning de la période (celles des jours de la vue Semaine). */
    private function planned(): Collection
    {
        return once(fn () => Task::query()->where('track', TaskTrack::InProduction)->where('state', '!=', TaskState::Archived)
            ->whereDate('due_on', '>=', $this->period->from)->whereDate('due_on', '<', $this->period->to)->get(['id', 'due_on', 'planned_minutes']));
    }

    public function timeKpi(): array
    {
        $t = $this->now()->totals();

        return self::kpi('Temps saisi', self::minutes($t['minutes']), self::plural($t['count'], 'saisie'),
            $this->delta($t['minutes'], $this->before()->totals()['minutes'], self::minutes(...)), $this->totalsUrl());
    }

    public function billableKpi(): array
    {
        $t = $this->now()->totals();

        return self::kpi('Part facturable', self::percent($t['share']), self::minutes($t['billable']).' facturables',
            $this->delta($t['share'], $this->before()->totals()['share'], self::points(...), true));
    }

    private function totalsUrl(): string
    {
        return TimeReport::getUrl(['par' => $this->period->unit, 'le' => $this->period->from->toDateString()]);
    }

    public function kpis(): array
    {
        $minutes = $this->now()->totals()['minutes'];
        $outside = $this->now()->outside();
        $share = $minutes ? $outside / $minutes : null;
        $beforeMinutes = $this->before()->totals()['minutes'];
        $planned = (int) $this->planned()->filter(fn (Task $t) => $t->due_on->lessThan($this->period->elapsedTo()))->sum('planned_minutes');
        $estimates = Track::estimatesOf(Track::closedBetween($this->period->from, $this->period->to));

        return [
            $this->timeKpi(),
            $this->billableKpi(),
            self::kpi('Prévu au planning', self::minutes($planned), $this->period->isCurrent() ? 'Jusqu\'à aujourd\'hui' : null,
                help: 'Temps prévu des tâches en production placées sur un jour de la période.'),
            self::kpi('Hors prévu', self::percent($share), self::minutes($outside).' hors des tâches du jour',
                $this->delta($share, $beforeMinutes ? $this->before()->outside() / $beforeMinutes : null, self::points(...), false),
                help: 'Temps saisi hors des tâches prévues ce jour-là, comme dans la Semaine. Une tâche déplacée ensuite à un autre jour compte comme hors prévu.'),
            self::kpi('Réel / estimé', self::percent($estimates['ratio']),
                $estimates['ratio'] === null ? 'Pas assez de recul : '.$estimates['tasks'].' tâche(s) sur '.Track::MIN_TASKS : self::plural($estimates['tasks'], 'tâche').' : '.self::minutes($estimates['spent']).' pour '.self::minutes($estimates['planned']).' prévues',
                help: 'Tâches terminées dans la période qui avaient un temps prévu : temps saisi ÷ temps prévu. Au-delà de 100 %, elles ont pris plus de temps que prévu.'),
        ];
    }

    public function timeBlock(): array
    {
        $rows = array_map(fn (array $s) => ['label' => $s['label'], 'bars' => [[[1, $s['billable']], [0, $s['minutes'] - $s['billable']]]],
            'text' => $s['minutes'] ? self::minutes($s['minutes']) : ''], $this->now()->series($this->period->unit));

        return self::bars('Temps saisi, '.$this->period->bucketTitle(), [[1, 'Facturable'], [0, 'Non facturable']], $rows);
    }

    private function plannedBlock(): array
    {
        $rows = array_map(function (array $s) {
            $planned = (int) $this->planned()->filter(fn (Task $t) => $t->due_on >= $s['from'] && $t->due_on < $s['to'])->sum('planned_minutes');

            return ['label' => $s['label'], 'bars' => [[[2, $planned]], [[1, $s['minutes'] - $s['outside']], [3, $s['outside']]]],
                'text' => $planned || $s['minutes'] ? self::minutes($planned).' / '.self::minutes($s['minutes']) : ''];
        }, $this->now()->series($this->period->unit));

        return self::bars('Prévu et saisi, '.$this->period->bucketTitle(), [[2, 'Prévu'], [1, 'Saisi sur les tâches du jour'], [3, 'Saisi hors prévu']], $rows);
    }

    public function blocks(): array
    {
        return [
            $this->timeBlock(),
            $this->plannedBlock(),
            self::table('Par client', [['Client'], ['Temps', true], ['Part du total', true], ['Facturable', true], ['Hors prévu', true]],
                array_map(fn (array $r) => [
                    ['text' => $r['client']?->name ?? 'Sans client', 'url' => $r['client'] ? ClientResource::getUrl('view', ['record' => $r['client']]) : null],
                    self::minutes($r['minutes']), self::percent($r['minutes'] / max(1, $this->now()->totals()['minutes'])), self::percent($r['share']), self::minutes($r['outside']),
                ], $this->now()->byClient()), full: true),
        ];
    }
}
