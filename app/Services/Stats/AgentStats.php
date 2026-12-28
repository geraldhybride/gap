<?php

namespace App\Services\Stats;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Models\ActivityLog;
use App\Models\AgentReport;
use App\Models\AgentRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques › Agents et Claude (0.17.2) : lancements par GAP, échecs, comptes rendus déposés, et écritures faites par
 * le connecteur Claude (journal). Onglet masqué tant qu'il n'y a rien (hasData()).
 */
class AgentStats extends Report
{
    public static function hasData(): bool
    {
        return ActivityLog::query()->exists() || AgentRun::query()->exists() || AgentReport::query()->exists();
    }

    public function since(): ?CarbonImmutable
    {
        return self::day(ActivityLog::query()->min('created_at'), AgentRun::query()->min('created_at'), AgentReport::query()->min('created_at'));
    }

    /** @param  class-string<ActivityLog|AgentRun|AgentReport>  $model */
    private static function between(string $model, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $model::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->get();
    }

    private function runs(): Collection
    {
        return once(fn () => self::between(AgentRun::class, $this->period->from, $this->period->to)->load('agent'));
    }

    private function reports(): Collection
    {
        return once(fn () => self::between(AgentReport::class, $this->period->from, $this->period->to));
    }

    private function writes(): Collection
    {
        return once(fn () => self::between(ActivityLog::class, $this->period->from, $this->period->to));
    }

    public function kpis(): array
    {
        $before = fn (string $model) => self::between($model, $this->period->previousFrom, $this->period->previousTo);
        $runs = $this->runs();
        $failed = $runs->where('status', '!=', 'launched')->count();
        $unread = AgentReport::query()->whereNull('read_at')->count();

        return [
            self::kpi('Écritures de Claude', (string) $this->writes()->count(), 'Tâches, temps, comptes rendus, demandes', $this->delta($this->writes()->count(), $before(ActivityLog::class)->count()), ActivityLogResource::getUrl()),
            self::kpi('Lancements d\'agents', (string) $runs->count(), 'À la main ou programmés', $this->delta($runs->count(), $before(AgentRun::class)->count()), AgentRunResource::getUrl()),
            self::kpi('Échecs', self::rate($failed, $runs->count()), 'Refusés ou manqués', alert: $failed > 0),
            self::kpi('Comptes rendus', (string) $this->reports()->count(), $unread ? self::plural($unread, 'non lu').' à ce jour' : 'Tous lus', $this->delta($this->reports()->count(), $before(AgentReport::class)->count()), AgentReportResource::getUrl()),
        ];
    }

    public function blocks(): array
    {
        $in = fn (Collection $items, array $b) => $items->filter(fn ($i) => $i->created_at >= $b['from'] && $i->created_at < $b['to'])->count();
        $rows = array_map(fn (array $b) => ['label' => $b['label'], 'bars' => [[[1, $w = $in($this->writes(), $b)]], [[2, $r = $in($this->runs(), $b)]]], 'text' => $w || $r ? $w.' / '.$r : ''], $this->period->buckets());

        return [
            self::bars('Écritures et lancements, '.$this->period->bucketTitle(), [[1, 'Écritures de Claude'], [2, 'Lancements d\'agents']], $rows),
            self::table('Écritures par type', [['Action'], ['Nombre', true]],
                $this->writes()->groupBy(fn (ActivityLog $l) => $l->actionLabel())->map->count()->sortDesc()
                    ->map(fn (int $count, string $label) => [$label, (string) $count])->values()->all()),
            self::table('Par agent', [['Agent'], ['Lancements', true], ['Échecs', true], ['Dernier lancement', true]],
                $this->runs()->groupBy('agent_id')->sortByDesc(fn (Collection $g) => $g->count())
                    ->map(fn (Collection $g) => [$g->first()->agent->name, (string) $g->count(), (string) $g->where('status', '!=', 'launched')->count(), $g->max('created_at')->format('d/m/Y H:i')])
                    ->values()->all(), empty: 'Aucun agent lancé par GAP sur cette période.'),
        ];
    }
}
