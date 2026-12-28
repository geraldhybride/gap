<?php

namespace App\Services\Time;

use App\Enums\TaskState;
use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Totaux du temps passé sur une période [du, au[ : touch time (saisies terminées), part facturable, par client et par
 * jour, semaine ou mois ; ratio TT / LD des tâches clôturées dans la période (efficacité du flux, au sens lean).
 */
class TimeStats
{
    public function __construct(private CarbonImmutable $from, private CarbonImmutable $to) {}

    /** Période d'une semaine, d'un mois ou d'une année contenant le jour donné. */
    public static function period(string $unit, CarbonImmutable $day): array
    {
        return match ($unit) {
            'annee' => [$day->startOfYear(), $day->startOfYear()->addYear()],
            'mois' => [$day->startOfMonth(), $day->startOfMonth()->addMonth()],
            default => [$day->startOfWeek(), $day->startOfWeek()->addWeek()],
        };
    }

    private function entries(): Collection
    {
        return once(fn () => TimeEntry::query()->finished()->between($this->from, $this->to)->with(['client', 'task'])->get());
    }

    /** @return array{minutes: int, billable: int, share: ?float, count: int} */
    public function totals(?Collection $entries = null): array
    {
        $entries ??= $this->entries();
        $minutes = (int) $entries->sum('minutes');
        $billable = (int) $entries->where('billable', true)->sum('minutes');

        return ['minutes' => $minutes, 'billable' => $billable, 'share' => $minutes ? $billable / $minutes : null, 'count' => $entries->count()];
    }

    /** Minutes saisies hors des tâches prévues le jour même (0.17.0, règle de la vue Semaine). */
    public function outside(?Collection $entries = null): int
    {
        return (int) ($entries ?? $this->entries())->filter(fn (TimeEntry $e) => $e->isOutsidePlan())->sum('minutes');
    }

    /** Par client, du plus long au plus court ; « Sans client » en dernier. */
    public function byClient(): array
    {
        return $this->entries()->groupBy(fn (TimeEntry $e) => $e->client_id ?? 0)
            ->map(fn (Collection $group, $id) => ['client' => $group->first()->client, 'id' => $id ?: null, 'outside' => $this->outside($group)] + $this->totals($group))
            ->sortBy([fn ($a, $b) => ($a['id'] === null) <=> ($b['id'] === null), fn ($a, $b) => $b['minutes'] <=> $a['minutes']])
            ->values()->all();
    }

    /**
     * Découpage d'une période : par jour (semaine), par semaine (mois) ou par mois (année).
     *
     * @return list<array{label: string, from: CarbonImmutable, to: CarbonImmutable}>
     */
    public static function buckets(string $unit, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $buckets = [];
        $cursor = $from;
        while ($cursor->lessThan($to)) {
            [$label, $next] = match ($unit) {
                'annee' => [$cursor->translatedFormat('F'), $cursor->addMonth()],
                'mois' => ['Semaine du '.$cursor->translatedFormat('j/m'), $cursor->startOfWeek()->addWeek()],
                default => [$cursor->translatedFormat('l j/m'), $cursor->addDay()],
            };
            $end = $next->greaterThan($to) ? $to : $next;
            $buckets[] = ['label' => $label, 'from' => $cursor, 'to' => $end];
            $cursor = $end;
        }

        return $buckets;
    }

    /** Totaux de chaque étape de la période (buckets()). */
    public function series(string $unit): array
    {
        return array_map(function (array $b) {
            $group = $this->entries()->filter(fn (TimeEntry $e) => $e->started_at->greaterThanOrEqualTo($b['from']) && $e->started_at->lessThan($b['to']));

            return $b + ['outside' => $this->outside($group)] + $this->totals($group);
        }, self::buckets($unit, $this->from, $this->to));
    }

    /** Tâches clôturées dans la période : nombre, TT, LD et ratio TT / LD. */
    public function flow(): array
    {
        $tasks = Task::query()->where('state', TaskState::Done)
            ->where('closed_at', '>=', $this->from)->where('closed_at', '<', $this->to)
            ->withSum('timeEntries', 'minutes')->get();
        $touch = (int) $tasks->sum(fn (Task $t) => $t->touchMinutes());
        $lead = (int) $tasks->sum(fn (Task $t) => $t->leadMinutes() ?? 0);

        return ['tasks' => $tasks->count(), 'touch' => $touch, 'lead' => $lead, 'ratio' => $lead ? $touch / $lead : null,
            'avg_lead' => $tasks->count() ? intdiv($lead, $tasks->count()) : null];
    }

    /** Temps d'un client sur le mois et l'année en cours (fiche client). */
    public static function forClient(Client $client, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $sum = fn (CarbonImmutable $from, CarbonImmutable $to) => [
            'minutes' => (int) $client->timeEntries()->finished()->between($from, $to)->sum('minutes'),
            'billable' => (int) $client->timeEntries()->finished()->between($from, $to)->where('billable', true)->sum('minutes'),
        ];

        return ['month' => $sum(...self::period('mois', $today)), 'year' => $sum(...self::period('annee', $today))];
    }
}
