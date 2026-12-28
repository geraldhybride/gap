<?php

namespace App\Services\Stats;

use App\Enums\TaskState;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\Task;
use App\Services\Commitments\Track;
use App\Services\Time\TimeStats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Clients (0.17.1) : temps, tâches, engagements et notes de chaque client sur la période, comparables
 * entre eux (tri par colonne : voir StatsClients::$sort).
 */
class ClientStats extends Report
{
    /** Colonnes triables : clé => libellé. */
    public const SORTS = ['minutes' => 'Temps', 'billable' => 'Facturable', 'created' => 'Créées', 'done' => 'Terminées', 'open' => 'Ouvertes', 'kept' => 'Engagements tenus', 'notes' => 'Notes', 'name' => 'Client'];

    public const COMPARES = false;

    public string $sort = 'minutes';

    public function since(): ?CarbonImmutable
    {
        return (new WorkTimeStats($this->period))->since();
    }

    /** @return Collection<int, array<string, mixed>> clients actifs dans la période */
    private function clients(): Collection
    {
        return once(function () {
            [$from, $to] = [$this->period->from, $this->period->to];
            $time = collect((new TimeStats($from, $to))->byClient())->keyBy(fn (array $r) => $r['id'] ?? 0);
            $created = Task::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->get(['id', 'client_id'])->countBy(fn (Task $t) => $t->client_id ?? 0);
            $closed = Track::closedBetween($from, $to)->groupBy(fn (Task $t) => $t->client_id ?? 0);
            $notes = ClientNote::query()->whereDate('occurred_on', '>=', $from)->whereDate('occurred_on', '<', $to)->get(['id', 'client_id'])->countBy('client_id');
            $open = Task::query()->whereIn('state', TaskState::open())->get(['id', 'client_id'])->countBy(fn (Task $t) => $t->client_id ?? 0);
            $ids = $time->keys()->merge($created->keys())->merge($closed->keys())->merge($notes->keys())->unique();
            $names = Client::query()->whereIn('id', $ids)->get()->keyBy('id');

            return $ids->map(function (int $id) use ($time, $created, $closed, $notes, $open, $names) {
                $record = Track::recordOf($closed->get($id, collect()));

                return ['client' => $names->get($id), 'name' => $names->get($id)?->name ?? 'Sans client', 'minutes' => $time[$id]['minutes'] ?? 0, 'billable' => $time[$id]['billable'] ?? 0,
                    'created' => $created->get($id, 0), 'done' => $closed->get($id, collect())->count(), 'open' => $open->get($id, 0), 'notes' => $notes->get($id, 0),
                    'kept' => $record['kept'], 'promised' => $record['total']];
            })->values();
        });
    }

    private function sorted(): Collection
    {
        $sort = array_key_exists($this->sort, self::SORTS) ? $this->sort : 'minutes';

        return $this->clients()->sortBy($sort === 'name' ? [['name', 'asc']] : [[$sort, 'desc'], ['minutes', 'desc'], ['name', 'asc']])->values();
    }

    public function kpis(): array
    {
        $clients = $this->clients()->whereNotNull('client');
        $external = $clients->reject(fn (array $r) => $r['client']->is_internal);
        $total = (int) $this->clients()->sum('minutes');
        $internal = (int) $clients->filter(fn (array $r) => $r['client']->is_internal)->sum('minutes');
        $top = $external->sortByDesc('minutes')->first();

        return [
            self::kpi('Clients suivis', (string) $external->count(), 'Clients externes avec du temps, une tâche ou une note'),
            self::kpi('Premier client', $top && $top['minutes'] ? self::percent($top['minutes'] / $total) : '—', $top && $top['minutes'] ? $top['name'].', '.self::minutes($top['minutes']) : 'Aucun temps saisi',
                url: $top && $top['minutes'] ? ClientResource::getUrl('view', ['record' => $top['client']]) : null, help: 'Part du client externe le plus suivi dans tout le temps saisi.'),
            self::kpi('Temps interne', $total ? self::percent($internal / $total) : '—', self::minutes($internal).' pour HC et Nematis'),
            self::kpi('Notes', (string) $clients->sum('notes'), 'Écrites sur la période'),
        ];
    }

    public function blocks(): array
    {
        $rows = $this->sorted();
        $top = $this->clients()->where('minutes', '>', 0)->sortBy([['minutes', 'desc'], ['name', 'asc']])->take(10);

        return [
            self::bars('Temps par client', [[1, 'Facturable'], [0, 'Non facturable']], $top->map(fn (array $r) => [
                'label' => $r['name'], 'bars' => [[[1, $r['billable']], [0, $r['minutes'] - $r['billable']]]], 'text' => self::minutes($r['minutes'])])->values()->all(),
                'Les 10 clients les plus suivis de la période.', 'Aucun temps saisi sur cette période.') + ['full' => true],
            ['sorts' => self::SORTS, 'sort' => $this->sort] + self::table('Comparer les clients',
                [['Client'], ['Temps', true], ['Facturable', true], ['Créées', true], ['Terminées', true], ['Ouvertes', true], ['Engagements tenus', true], ['Notes', true]],
                $rows->map(fn (array $r) => [
                    ['text' => $r['name'], 'url' => $r['client'] ? ClientResource::getUrl('view', ['record' => $r['client']]) : null],
                    self::minutes($r['minutes']), self::minutes($r['billable']), (string) $r['created'], (string) $r['done'], (string) $r['open'],
                    $r['promised'] ? $r['kept'].' sur '.$r['promised'] : '—', (string) $r['notes'],
                ])->all(), 'Tâches ouvertes : aujourd\'hui. Le reste suit la période. Un clic sur un titre de colonne trie le tableau.', full: true),
        ];
    }
}
