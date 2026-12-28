<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Stats\StatsOverview;
use App\Filament\Pages\Stats\StatsTasks;
use App\Models\Client;
use App\Models\Task;
use App\Models\TaskSnapshot;
use App\Models\TimeEntry;
use App\Services\Stats\OverviewStats;
use App\Services\Stats\Period;
use App\Services\Stats\TaskStats;
use App\Services\Stats\WorkTimeStats;
use App\Services\Time\TimeTracker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Rubrique Statistiques (0.17.0) : période, écarts, relevé quotidien, chiffres de chaque onglet. */
class StatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00')); // mercredi
    }

    private function log(?Task $task, string $day, int $minutes, ?Client $client = null): TimeEntry
    {
        return app(TimeTracker::class)->log($task, $client, CarbonImmutable::parse($day), $minutes);
    }

    /** Tâche terminée le jour donné, créée $lead jours plus tôt. */
    private function done(string $closed, int $lead = 1, array $fields = []): Task
    {
        $task = Task::create(['name' => 'Finie', ...$fields]);
        $task->forceFill(['created_at' => CarbonImmutable::parse($closed)->subDays($lead), 'closed_at' => CarbonImmutable::parse($closed), 'state' => TaskState::Done])->save();

        return $task;
    }

    private function kpi(array $kpis, string $label): array
    {
        return collect($kpis)->firstWhere('label', $label);
    }

    private function block(array $blocks, string $title): array
    {
        return collect($blocks)->first(fn (array $b) => str_starts_with($b['title'], $title));
    }

    public function test_a_running_period_is_compared_up_to_the_same_day(): void
    {
        $week = Period::make('semaine');
        $this->assertSame(['2026-12-14 00:00', '2026-12-21 00:00'], [$week->from->format('Y-m-d H:i'), $week->to->format('Y-m-d H:i')]);
        $this->assertSame(['2026-12-07 00:00', '2026-12-09 15:00'], [$week->previousFrom->format('Y-m-d H:i'), $week->previousTo->format('Y-m-d H:i')]);
        $this->assertTrue($week->isCurrent());

        $past = $week->shifted(-1);
        $this->assertFalse($past->isCurrent());
        $this->assertSame('2026-12-07', $past->previousTo->toDateString(), 'Période finie : comparée à la précédente entière.');
        $this->assertTrue($past->shifted(5)->isCurrent(), 'Jamais dans l\'avenir.');

        $this->travelTo(CarbonImmutable::parse('2027-03-31 10:00'));
        $month = Period::make('mois');
        $this->assertSame('2027-03-01', $month->previousTo->toDateString(), 'Le 31 mars : février entier, sans déborder.');
        $this->assertSame('2026-01-01', Period::make('annee')->previousFrom->toDateString());
        $this->assertSame('mois', Period::make('siecle')->unit);
    }

    public function test_task_figures_and_gaps(): void
    {
        $client = Client::create(['name' => 'Mairie de Test']);
        $this->done('2026-12-01 09:00');                                      // les données couvrent la semaine d'avant
        $this->done('2026-12-08 09:00');                                      // semaine d'avant, avant mercredi 15 h
        $this->done('2026-12-10 09:00');                                      // semaine d'avant, après : pas comptée dans l'écart
        $this->done('2026-12-14 09:00', 2, ['client_id' => $client->id]);
        $this->done('2026-12-15 09:00', 4, ['client_id' => $client->id]);
        Task::create(['name' => 'En retard', 'due_on' => '2026-12-10', 'track' => TaskTrack::InProduction]);

        $stats = new TaskStats(Period::make('semaine'));
        $done = $this->kpi($stats->kpis(), 'Tâches terminées');
        $this->assertSame(['2', '+1', 'good'], [$done['value'], $done['delta']['text'], $done['delta']['tone']]);
        $lead = $this->kpi($stats->kpis(), 'Délai moyen');
        $this->assertSame(['3 j', '+2 j', 'bad'], [$lead['value'], $lead['delta']['text'], $lead['delta']['tone']]);
        $this->assertSame('1', $this->kpi($stats->kpis(), 'En retard')['value']);
        $this->assertNull($stats->notice());

        $rows = $this->block($stats->blocks(), 'Par client')['rows'];
        $this->assertSame(['Mairie de Test', '2'], [$rows[0][0]['text'], $rows[0][2]]);
        $this->assertCount(7, $this->block($stats->blocks(), 'Créées et terminées')['rows']);
    }

    public function test_no_gap_before_the_first_data_and_empty_periods_do_not_fail(): void
    {
        foreach (Period::UNITS as $unit => $label) {
            foreach ([OverviewStats::class, TaskStats::class, WorkTimeStats::class] as $class) {
                $report = new $class(Period::make($unit));
                $this->assertNotEmpty($report->kpis());
                $report->blocks();
                $this->assertFalse($report->comparable());
                $this->assertStringContainsString('Aucune donnée', $report->notice());
            }
        }
        $this->log(null, '2026-12-15', 30);
        $time = new WorkTimeStats(Period::make('semaine'));
        $this->assertNull($this->kpi($time->kpis(), 'Temps saisi')['delta'], 'Semaine d\'avant non couverte.');
        $this->assertStringContainsString('commencent le 15/12/2026', $time->notice());
        $this->assertStringContainsString('Aucune donnée sur cette période', (new WorkTimeStats(Period::make('semaine', CarbonImmutable::parse('2026-11-02'))))->notice());
    }

    public function test_time_planned_and_outside_the_plan_follow_the_week_rule(): void
    {
        $client = Client::create(['name' => 'Client test']);
        $planned = Task::create(['name' => 'Prévue', 'client_id' => $client->id, 'track' => TaskTrack::InProduction, 'due_on' => '2026-12-14', 'planned_minutes' => 120]);
        Task::create(['name' => 'Vendredi', 'track' => TaskTrack::InProduction, 'due_on' => '2026-12-18', 'planned_minutes' => 60]);
        $this->log($planned, '2026-12-14', 90);
        $this->log($planned, '2026-12-15', 30);  // un autre jour
        $this->log(null, '2026-12-15', 60);      // sans tâche ni client : non facturable
        $archived = Task::create(['name' => 'Archivée', 'track' => TaskTrack::InProduction, 'due_on' => '2026-12-16', 'state' => TaskState::Archived]);
        $this->assertTrue($this->log($archived, '2026-12-16', 20)->isOutsidePlan());

        $stats = new WorkTimeStats(Period::make('semaine'));
        $this->assertSame('3 h 20', $this->kpi($stats->kpis(), 'Temps saisi')['value']);
        $this->assertSame('2 h 00', $this->kpi($stats->kpis(), 'Prévu au planning')['value'], 'Vendredi n\'est pas encore passé.');
        $outside = $this->kpi($stats->kpis(), 'Hors prévu');
        $this->assertSame(['55 %', '1 h 50 hors des tâches du jour'], [$outside['value'], $outside['sub']]);
        $this->assertStringContainsString('Pas assez de recul', $this->kpi($stats->kpis(), 'Réel / estimé')['sub']);
        $this->assertSame([[[2, 120]], [[1, 90], [3, 0]]], $this->block($stats->blocks(), 'Prévu et saisi')['rows'][0]['bars']);
    }

    public function test_the_evening_snapshot_feeds_the_stock(): void
    {
        $task = Task::create(['name' => 'Ouverte', 'due_on' => '2026-12-10']);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:50'));
        $this->artisan('stats:releve')->assertSuccessful();
        Task::create(['name' => 'Ajoutée le soir']);
        $this->artisan('stats:releve')->assertSuccessful();
        $this->assertSame(1, TaskSnapshot::count(), 'Un seul relevé par jour, le dernier.');
        $this->assertSame([2, 1, 2], array_values(TaskSnapshot::sole()->only(['open', 'late', 'inbox'])));

        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00'));
        $task->update(['state' => TaskState::Done]);
        $rows = $this->block((new TaskStats(Period::make('semaine')))->blocks(), 'Ouvertes et en retard')['rows'];
        $this->assertSame(['Non relevé', '2 / 1', '1 / 0'], array_column($rows, 'text'), 'Lundi non relevé, mardi relevé, aujourd\'hui en direct ; rien pour les jours à venir.');
    }

    public function test_screens_open_and_keep_the_period_from_tab_to_tab(): void
    {
        $user = $this->signIn();
        $this->log(null, '2026-12-15', 75, Client::create(['name' => 'Client test']));

        $this->get('/statistiques')->assertOk()->assertSee('Vue d\'ensemble')->assertSee('Décembre 2026')->assertSee('1 h 15');
        Livewire::test(StatsOverview::class)->set('unit', 'semaine')->call('shift', -1)->assertSet('day', '2026-12-07')->assertSee('Semaine du 7 décembre');
        $this->assertSame('semaine', $user->fresh()->preference('stats.unit'));
        Livewire::test(StatsTasks::class)->assertSet('unit', 'semaine')->assertSet('day', '2026-12-07')->call('today')->assertSet('day', null);
        $this->get('/statistiques/taches?par=annee')->assertOk()->assertSee('Année 2026');
        $this->get('/statistiques/temps?par=semaine&le=2026-12-15')->assertOk()->assertSee('Client test');
        $this->get('/statistiques?par=xx&le=nimporte')->assertOk();
    }
}
