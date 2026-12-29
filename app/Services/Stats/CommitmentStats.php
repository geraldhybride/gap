<?php

namespace App\Services\Stats;

use App\Enums\CommitmentLevel;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaskCommitments;
use App\Models\CommitmentChange;
use App\Models\Task;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Commitments\Track;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Engagements (0.17.1) : engagements terminés dans la période (tenus, sans report, retard moyen, même
 * calcul que le bilan de Tâches › Engagements), pris et reportés dans la période, avec les motifs.
 */
class CommitmentStats extends Report
{
    public const CHANGES = 20;

    public function since(): ?CarbonImmutable
    {
        return self::day(CommitmentChange::query()->min('created_at'));
    }

    /** Tâches promises terminées dans la période. */
    private function closed(): Collection
    {
        return once(fn () => Track::closedBetween($this->period->from, $this->period->to)->filter(fn (Task $t) => $t->promised_on !== null)->values());
    }

    /** Changements de date promise de la période, le plus récent d'abord. */
    private function changes(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return CommitmentChange::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->with('task.client')->latest('created_at')->latest('id')->get();
    }

    private function changesNow(): Collection
    {
        return once(fn () => $this->changes($this->period->from, $this->period->to));
    }

    private static function taken(Collection $changes): int
    {
        return $changes->whereNull('old_promised_on')->count();
    }

    private static function postponed(Collection $changes): Collection
    {
        return $changes->filter(fn (CommitmentChange $c) => $c->old_promised_on && $c->new_promised_on?->greaterThan($c->old_promised_on));
    }

    public function keptKpi(): array
    {
        $record = Track::recordOf($this->closed());
        $before = Track::recordOf(Track::closedBetween($this->period->previousFrom, $this->period->previousTo));
        $enough = min($record['total'], $before['total']) >= Track::MIN_TASKS;

        return self::kpi('Engagements tenus', self::rate($record['kept'], $record['total']),
            match (true) {
                $record['total'] === 0 => 'Aucun engagement terminé',
                // La valeur est déjà « 3 sur 4 » : ne pas la répéter.
                $record['total'] < Track::MIN_TASKS => 'Parmi les engagements terminés',
                default => $record['kept'].' sur '.$record['total'].' engagements terminés',
            },
            $enough ? $this->delta($record['kept'] / $record['total'], $before['kept'] / $before['total'], self::points(...), true) : null,
            help: 'Tâches promises terminées dans la période, au plus tard à leur dernière date promise.');
    }

    public function kpis(): array
    {
        $record = Track::recordOf($this->closed());
        $now = $this->changesNow();
        $before = $this->changes($this->period->previousFrom, $this->period->previousTo);
        $plan = CommitmentPlanner::current();
        $alerts = $plan->count(CommitmentLevel::Overdue) + $plan->count(CommitmentLevel::Impossible);

        return [
            $this->keptKpi(),
            self::kpi('Tenus sans report', self::rate($record['kept_first'], $record['total']), 'À la première date promise'),
            self::kpi('Retard moyen', $record['average_delay'] === null ? '—' : str_replace('.', ',', (string) $record['average_delay']).' j',
                $record['late'] ? self::plural($record['late'], 'engagement').' en retard' : 'Aucun retard'),
            self::kpi('Engagements pris', (string) self::taken($now), null, $this->delta(self::taken($now), self::taken($before))),
            self::kpi('Reports', (string) self::postponed($now)->count(), 'Dates promises repoussées', $this->delta(self::postponed($now)->count(), self::postponed($before)->count(), better: false)),
            self::kpi('En cours', (string) $plan->count(), $alerts ? $alerts.' dépassé(s) ou intenable(s)' : 'Aujourd\'hui, tous tenables', url: TaskCommitments::getUrl(), alert: $alerts > 0),
        ];
    }

    public function blocks(): array
    {
        $rows = array_map(function (array $b) {
            $record = Track::recordOf($this->closed()->filter(fn (Task $t) => $t->closed_at >= $b['from'] && $t->closed_at < $b['to']));

            return ['label' => $b['label'], 'bars' => [[[1, $record['kept']], [3, $record['late']]]], 'text' => $record['total'] ? $record['kept'].' sur '.$record['total'] : ''];
        }, $this->period->buckets());

        $task = fn (?Task $t) => $t ? ['text' => $t->cardName(), 'url' => Dashboard::taskUrl($t)] : '—';

        return [
            self::bars('Tenus et en retard, '.$this->period->bucketTitle(), [[1, 'Tenus'], [3, 'En retard']], $rows),
            self::table('Par client', [['Client'], ['Tenus', true], ['Terminés', true]],
                $this->closed()->groupBy(fn (Task $t) => $t->client?->name ?? 'Sans client')
                    ->map(fn (Collection $tasks, string $name) => ['name' => $name] + Track::recordOf($tasks))
                    ->sortBy([['total', 'desc'], ['name', 'asc']])
                    ->map(fn (array $r) => [$r['name'], (string) $r['kept'], (string) $r['total']])->values()->all()),
            self::table('Terminés en retard', [['Tâche'], ['Client'], ['Promis le', true], ['Terminé le', true], ['Retard', true]],
                $this->closed()->filter(fn (Task $t) => Track::delay($t) > 0)->sortByDesc(fn (Task $t) => Track::delay($t))
                    ->map(fn (Task $t) => [$task($t), $t->client?->name ?? '—', $t->promised_on->format('d/m/Y'), $t->closed_at->format('d/m/Y'), ['text' => Track::delay($t).' j', 'bad' => true]])
                    ->values()->all(), empty: 'Aucun engagement terminé en retard sur cette période.', full: true),
            self::table('Reports et motifs', [['Tâche'], ['Client'], ['Changement'], ['Motif'], ['Le', true]],
                $this->changesNow()->filter(fn (CommitmentChange $c) => $c->old_promised_on !== null)->take(self::CHANGES)
                    ->map(fn (CommitmentChange $c) => [$task($c->task), $c->task?->client?->name ?? '—', $c->label(), $c->reason ?? 'Sans motif', $c->created_at->format('d/m/Y')])
                    ->values()->all(), 'Dates promises changées ou retirées, les '.self::CHANGES.' dernières.', 'Aucune date promise changée sur cette période.', true),
        ];
    }
}
