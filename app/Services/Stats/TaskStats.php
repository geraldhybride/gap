<?php

namespace App\Services\Stats;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TasksDone;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Task;
use App\Models\TaskSnapshot;
use App\Services\Time\TimeStats;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Tâches (0.17.0) : créées et terminées, délai moyen (même calcul que Temps › Totaux), stock d'après le
 * relevé de chaque soir (TaskSnapshot), répartition par client, type et canal, tâches ouvertes les plus anciennes.
 */
class TaskStats extends Report
{
    public const OLDEST = 10;

    /** Tâches reprises de Notion exclues : leur date de création est antérieure à GAP. */
    public function since(): ?CarbonImmutable
    {
        return self::day(Task::query()->whereNull('notion_id')->min('created_at'), Task::query()->min('closed_at'));
    }

    /** Les tâches reprises de Notion gardent leur date de création : elles apparaissent avant le début des données. */
    public function notice(): ?string
    {
        $notice = parent::notice();
        $since = $this->since();
        $imported = $notice !== null && $since !== null
            && $this->createdNow()->contains(fn (Task $t) => $t->notion_id !== null && $t->created_at->lessThan($since->startOfDay()));

        return $imported ? $notice.' Les tâches créées avant viennent de la reprise de Notion.' : $notice;
    }

    private function created(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Task::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->with(['client', 'type', 'channel'])->get();
    }

    private function done(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Task::query()->where('state', TaskState::Done)->where('closed_at', '>=', $from)->where('closed_at', '<', $to)
            ->with(['client', 'type', 'channel'])->get();
    }

    private function createdNow(): Collection
    {
        return once(fn () => $this->created($this->period->from, $this->period->to));
    }

    private function doneNow(): Collection
    {
        return once(fn () => $this->done($this->period->from, $this->period->to));
    }

    public function createdKpi(): array
    {
        $count = $this->createdNow()->count();

        return self::kpi('Tâches créées', (string) $count, null, $this->delta($count, $this->created($this->period->previousFrom, $this->period->previousTo)->count()));
    }

    public function doneKpi(): array
    {
        $count = $this->doneNow()->count();
        $gap = $this->createdNow()->count() - $count;

        return self::kpi('Tâches terminées', (string) $count,
            match (true) {
                $gap > 0 => self::plural($gap, 'créée').' de plus que terminées',
                $gap < 0 => self::plural(-$gap, 'terminée').' de plus que créées',
                default => 'Autant que de créées',
            },
            $this->delta($count, $this->done($this->period->previousFrom, $this->period->previousTo)->count(), better: true), TasksDone::getUrl());
    }

    public function leadKpi(): array
    {
        $now = (new TimeStats($this->period->from, $this->period->to))->flow()['avg_lead'];
        $before = (new TimeStats($this->period->previousFrom, $this->period->previousTo))->flow()['avg_lead'];
        $median = $this->doneNow()->map(fn (Task $t) => $t->leadMinutes())->filter(fn ($m) => $m !== null)->median();

        return self::kpi('Délai moyen', Duration::long($now), $median === null ? null : 'Une tâche sur deux en moins de '.Duration::long((int) $median),
            $this->delta($now, $before, fn ($m) => Duration::long((int) $m), false), help: 'Lead time : de la création à la clôture des tâches terminées dans la période. Quelques tâches très anciennes tirent la moyenne vers le haut.');
    }

    public function lateKpi(): array
    {
        $late = TaskSnapshot::figures()['late'];

        return self::kpi('En retard', (string) $late, 'Aujourd\'hui', url: Dashboard::tasksUrl(['due' => ['value' => 'late']]), alert: $late > 0);
    }

    public function inboxKpi(): array
    {
        return self::kpi('Inbox à trier', (string) TaskSnapshot::figures()['inbox'], 'Aujourd\'hui', url: Dashboard::tasksUrl(['track' => ['values' => [TaskTrack::Inbox->value]]]));
    }

    public function kpis(): array
    {
        $figures = TaskSnapshot::figures();

        return [
            $this->createdKpi(),
            $this->doneKpi(),
            $this->leadKpi(),
            self::kpi('Tâches ouvertes', (string) $figures['open'], 'Aujourd\'hui, dont '.self::plural($figures['promised'], 'promise'), url: Dashboard::tasksUrl()),
            $this->lateKpi(),
            $this->inboxKpi(),
        ];
    }

    public function flowBlock(): array
    {
        $created = $this->createdNow();
        $done = $this->doneNow();
        $rows = array_map(function (array $b) use ($created, $done) {
            $c = $created->filter(fn (Task $t) => $t->created_at >= $b['from'] && $t->created_at < $b['to'])->count();
            $d = $done->filter(fn (Task $t) => $t->closed_at >= $b['from'] && $t->closed_at < $b['to'])->count();

            return ['label' => $b['label'], 'bars' => [[[2, $c]], [[1, $d]]], 'text' => $c || $d ? $c.' / '.$d : ''];
        }, $this->period->buckets());

        return self::bars('Créées et terminées, '.$this->period->bucketTitle(), [[2, 'Créées'], [1, 'Terminées']], $rows);
    }

    private function stockBlock(): array
    {
        $snapshots = TaskSnapshot::query()->where('day', '>=', $this->period->from->toDateString())->where('day', '<', $this->period->to->toDateString())->orderBy('day')->get();
        $today = CarbonImmutable::today();
        $rows = [];
        foreach ($this->period->buckets() as $b) {
            if ($b['from']->greaterThan($today)) {
                break;
            }
            $f = $today->lessThan($b['to']) ? TaskSnapshot::figures()
                : $snapshots->last(fn (TaskSnapshot $s) => $s->day >= $b['from']->toDateString() && $s->day < $b['to']->toDateString())?->only(TaskSnapshot::FIGURES);
            $rows[] = ['label' => $b['label'], 'bars' => [[[2, $f['open'] ?? 0]], [[3, $f['late'] ?? 0]]],
                'text' => $f ? $f['open'].' / '.$f['late'] : 'Non relevé'];
        }
        $first = TaskSnapshot::query()->min('day');

        return self::bars('Ouvertes et en retard, '.$this->period->bucketTitle(), [[2, 'Ouvertes'], [3, 'En retard']], $rows,
            'Situation à la fin de chaque étape, relevée chaque soir '.($first ? 'depuis le '.CarbonImmutable::parse($first)->format('d/m/Y') : 'à partir d\'aujourd\'hui').'.');
    }

    /** @param  callable(Task): array{0: string, 1: ?string}  $key  libellé et lien */
    private function breakdown(string $title, string $column, callable $key): array
    {
        $rows = [];
        foreach (['created' => $this->createdNow(), 'done' => $this->doneNow()] as $field => $tasks) {
            foreach ($tasks as $task) {
                [$label, $url] = $key($task);
                $rows[$label] ??= ['label' => $label, 'url' => $url, 'created' => 0, 'done' => 0];
                $rows[$label][$field]++;
            }
        }
        $rows = collect($rows)->sortBy([['done', 'desc'], ['created', 'desc'], ['label', 'asc']])->values();

        return self::table($title, [[$column], ['Créées', true], ['Terminées', true]],
            $rows->map(fn (array $r) => [['text' => $r['label'], 'url' => $r['url']], (string) $r['created'], (string) $r['done']])->all());
    }

    private function oldestBlock(): array
    {
        $tasks = Task::query()->open()->with('client')->orderBy('created_at')->orderBy('id')->limit(self::OLDEST)->get();

        return self::table('Tâches ouvertes les plus anciennes', [['Tâche'], ['Client'], ['Suivi'], ['Créée le', true], ['Âge', true]],
            $tasks->map(fn (Task $t) => [
                ['text' => $t->cardName(), 'url' => Dashboard::taskUrl($t)], $t->client?->name ?? '—', $t->track->getLabel(),
                $t->created_at->format('d/m/Y'), Duration::long($t->leadMinutes()),
            ])->all(), 'Aujourd\'hui, quelle que soit la période affichée.', 'Aucune tâche ouverte.', true);
    }

    public function blocks(): array
    {
        return [
            $this->flowBlock(),
            $this->stockBlock(),
            $this->breakdown('Par client', 'Client', fn (Task $t) => [$t->client?->name ?? 'Sans client', $t->client ? ClientResource::getUrl('view', ['record' => $t->client]) : null]),
            $this->breakdown('Par type', 'Type', fn (Task $t) => [$t->type?->label ?? 'Sans type', null]),
            $this->breakdown('Par canal', 'Canal', fn (Task $t) => [$t->channel?->label ?? 'Sans canal', null]),
            $this->oldestBlock(),
        ];
    }
}
