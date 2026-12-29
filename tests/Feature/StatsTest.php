<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Stats\StatsClients;
use App\Filament\Pages\Stats\StatsOverview;
use App\Filament\Pages\Stats\StatsTasks;
use App\Models\ActivityLog;
use App\Models\Agent;
use App\Models\AgentRun;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\Objective;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskSnapshot;
use App\Models\TimeEntry;
use App\Services\Stats\AgendaStats;
use App\Services\Stats\AgentStats;
use App\Services\Stats\ClientStats;
use App\Services\Stats\CommitmentStats;
use App\Services\Stats\NoteStats;
use App\Services\Stats\OverviewStats;
use App\Services\Stats\Period;
use App\Services\Stats\ProjectStats;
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
            foreach ([OverviewStats::class, TaskStats::class, WorkTimeStats::class, CommitmentStats::class, ProjectStats::class, ClientStats::class, AgendaStats::class, NoteStats::class, AgentStats::class] as $class) {
                $report = new $class(Period::make($unit));
                $this->assertNotEmpty($report->kpis());
                $report->blocks();
                $this->assertFalse($report->comparable());
                $this->assertMatchesRegularExpression('/^(Temps saisi. )?Aucun/', $report->notice());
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

    public function test_commitments_kept_postponed_and_their_reasons(): void
    {
        $client = Client::create(['name' => 'Mairie de Test']);
        $promise = fn (string $on) => ['client_id' => $client->id, 'planned_minutes' => 60, 'promised_on' => $on];
        $this->done('2026-12-14 09:00', 1, $promise('2026-12-15'));
        $late = $this->done('2026-12-16 09:00', 3, $promise('2026-12-14'));
        $late->update(['name' => 'Livrée tard']);
        $open = Task::create(['name' => 'Reportée', ...$promise('2026-12-18')]);
        $open->update(['promised_on' => '2026-12-22', 'promise_reason' => 'Contenus manquants']);
        $open->update(['promised_on' => '2026-12-21', 'promise_reason' => 'Contenus reçus']);

        $stats = new CommitmentStats(Period::make('semaine'));
        $kept = $this->kpi($stats->kpis(), 'Engagements tenus');
        $this->assertSame(['1 sur 2', null], [$kept['value'], $kept['delta']], 'Trop peu pour un pourcentage.');
        $this->assertSame('2 j', $this->kpi($stats->kpis(), 'Retard moyen')['value']);
        $this->assertSame('3', $this->kpi($stats->kpis(), 'Engagements pris')['value']);
        $this->assertSame('1', $this->kpi($stats->kpis(), 'Reports')['value'], 'Une date avancée n\'est pas un report.');
        $this->assertSame('Livrée tard', $this->block($stats->blocks(), 'Terminés en retard')['rows'][0][0]['text']);
        $this->assertSame(['Avancé de 1 j', 'Reporté de 4 j'], array_column($this->block($stats->blocks(), 'Reports et motifs')['rows'], 2));
        $overview = $this->kpi((new OverviewStats(Period::make('semaine')))->kpis(), 'Engagements tenus');
        $this->assertSame('1 sur 2', $overview['value'], 'Même chiffre dans la vue d\'ensemble.');
        $this->assertStringContainsString('/statistiques/engagements', $overview['url']);
    }

    public function test_kept_commitments_read_as_kept_out_of_finished(): void
    {
        foreach (range(1, 4) as $i) {
            $this->done('2026-12-15 10:00', 3, ['planned_minutes' => 60, 'promised_on' => $i === 1 ? '2026-12-14' : '2026-12-15']);
        }
        $stats = new CommitmentStats(Period::make('mois'));
        $this->assertContains('3 sur 4', array_column($this->block($stats->blocks(), 'Tenus et en retard')['rows'], 'text'));
        $kept = $this->kpi($stats->kpis(), 'Engagements tenus');
        $this->assertSame(['3 sur 4', 'Parmi les engagements terminés'], [$kept['value'], $kept['sub']]);

        $this->done('2026-12-15 10:00', 3, ['planned_minutes' => 60, 'promised_on' => '2026-12-15']);
        $kept = $this->kpi((new CommitmentStats(Period::make('mois')))->kpis(), 'Engagements tenus');
        $this->assertSame(['80 %', '4 sur 5 engagements terminés'], [$kept['value'], $kept['sub']]);
    }

    public function test_tasks_imported_from_notion_are_explained(): void
    {
        $this->done('2026-12-15 10:00');
        $this->assertStringNotContainsString('Notion', (string) (new TaskStats(Period::make('mois')))->notice());

        $old = Task::create(['name' => 'Ancienne']);
        $old->forceFill(['notion_id' => 'n-1', 'created_at' => CarbonImmutable::parse('2026-12-02')])->save();
        $this->assertStringContainsString('commencent le 14/12/2026. Les tâches créées avant viennent de la reprise de Notion.', (new TaskStats(Period::make('mois')))->notice());
        $this->assertNull((new TaskStats(Period::make('semaine')))->notice());
    }

    public function test_projects_and_objectives_with_time_and_idleness(): void
    {
        $client = Client::create(['name' => 'Bonzom']);
        $objective = Objective::create(['name' => 'Migration serveur']);
        $project = Project::create(['name' => 'Bascule', 'client_id' => $client->id, 'objective_id' => $objective->id, 'ends_on' => '2026-12-10']);
        $idle = Project::create(['name' => 'Endormi', 'client_id' => $client->id]);
        $idle->forceFill(['created_at' => '2026-11-01 09:00'])->save();
        $task = Task::create(['name' => 'Copie', 'client_id' => $client->id, 'project_id' => $project->id, 'planned_minutes' => 60]);
        $this->log($task, '2026-12-15', 90);
        $this->log($task, '2026-12-01', 30);
        $this->log(null, '2026-12-15', 90, $client);

        $stats = new ProjectStats(Period::make('semaine'));
        $this->assertSame(['1 h 30', '50 % du temps saisi'], array_values(array_intersect_key($this->kpi($stats->kpis(), 'Temps sur les projets'), ['value' => 1, 'sub' => 1])));
        $this->assertSame('1', $this->kpi($stats->kpis(), 'Sans activité')['value']);
        $this->assertSame('1', $this->kpi($stats->kpis(), 'Date dépassée')['value']);
        $row = $this->block($stats->blocks(), 'Projets')['rows'][0];
        $this->assertSame(['Bascule (Bonzom)', '1 h 30', '2 h 00 / 1 h 00', true], [$row[0]['text'], $row[3], $row[4]['text'], $row[4]['bad']]);
        $this->assertSame('1 h 30', $this->block($stats->blocks(), 'Objectifs')['rows'][0][3]);
    }

    public function test_clients_are_compared_and_sorted(): void
    {
        $this->signIn();
        $a = Client::create(['name' => 'Alpha']);
        $b = Client::create(['name' => 'Beta']);
        $this->log(null, '2026-12-15', 120, $a);
        $this->log(null, '2026-12-15', 30, $b);
        $this->log(null, '2026-12-15', 50, Client::query()->where('name', 'HC')->first());
        $this->done('2026-12-15 09:00', 1, ['client_id' => $b->id]);
        ClientNote::create(['client_id' => $b->id, 'occurred_on' => '2026-12-14', 'title' => 'Appel', 'body' => '<p>x</p>']);
        Client::create(['name' => 'Dormant']);

        $stats = new ClientStats(Period::make('semaine'));
        $this->assertSame('2', $this->kpi($stats->kpis(), 'Clients suivis')['value']);
        $this->assertSame(['60 %', 'Alpha, 2 h 00'], [$this->kpi($stats->kpis(), 'Premier client')['value'], $this->kpi($stats->kpis(), 'Premier client')['sub']]);
        $this->assertSame('25 %', $this->kpi($stats->kpis(), 'Temps interne')['value']);
        $names = fn (array $blocks) => array_map(fn (array $r) => $r[0]['text'], $this->block($blocks, 'Comparer')['rows']);
        $this->assertSame(['Alpha', 'HC', 'Beta'], $names($stats->blocks()));
        $this->assertSame(['Beta', 'Alpha', 'HC'], $names(Livewire::test(StatsClients::class)->set('unit', 'semaine')->set('sort', 'notes')->viewData('blocks')));
        Livewire::test(StatsClients::class)->set('sort', 'pirate')->assertOk();
    }

    private function event(string $title, string $from, string $to, bool $allDay = false): void
    {
        CalendarEvent::create(['google_id' => $title.$from, 'summary' => $title, 'starts_at' => $from, 'ends_at' => $to, 'all_day' => $allDay]);
    }

    public function test_meetings_overlap_once_and_absences_leave_the_working_days(): void
    {
        $this->event('Ancien', '2026-12-01 09:00', '2026-12-01 10:00');
        $this->event('Semaine d\'avant', '2026-12-09 16:00', '2026-12-09 17:00');      // même jour, compté jusqu'au soir
        $this->event('Client A', '2026-12-14 09:00', '2026-12-14 11:00');
        $this->event('Client B', '2026-12-14 10:00', '2026-12-14 12:00');               // chevauche A
        $this->event('Point Kanban HC', '2026-12-16 09:00', '2026-12-16 10:00');
        $this->event('Client A', '2026-12-18 09:00', '2026-12-18 10:30');               // à venir
        $this->event('Congés Gérald', '2026-12-15 00:00', '2026-12-16 00:00', true);
        $slot = Task::create(['name' => 'Créneau']);
        CalendarEvent::query()->create(['google_id' => 'slot', 'summary' => 'Créneau', 'starts_at' => '2026-12-16 11:00', 'ends_at' => '2026-12-16 12:00', 'task_id' => $slot->id]);

        $stats = new AgendaStats(Period::make('semaine'));
        $time = $this->kpi($stats->kpis(), 'Temps en rendez-vous');
        $this->assertSame(['4 h 00', 'Et 1 h 30 à venir', '+3 h 00'], [$time['value'], $time['sub'], $time['delta']['text']]);
        $share = $this->kpi($stats->kpis(), 'Part de la journée');
        $this->assertSame(['25 %', '2 jours ouvrés'], [$share['value'], $share['sub']], '4 h sur deux jours de 8 h, mardi absent.');
        $this->assertSame('1', $this->kpi($stats->kpis(), 'Jours d\'absence')['value']);
        $this->assertSame([[[1, 180], [0, 0]]], $this->block($stats->blocks(), 'Rendez-vous, par jour')['rows'][0]['bars']);
        $this->assertSame(['Client A', '2', '3 h 30'], $this->block($stats->blocks(), 'Rendez-vous les plus longs')['rows'][0]);
    }

    public function test_notes_and_agents(): void
    {
        $this->signIn();
        $this->get('/statistiques')->assertOk()->assertDontSee('Agents et Claude');

        $client = Client::create(['name' => 'Alpha']);
        foreach (['2026-12-01', '2026-12-09', '2026-12-10', '2026-12-15', '2026-12-16'] as $day) {
            ClientNote::create(['client_id' => $client->id, 'occurred_on' => $day, 'title' => 'Note', 'body' => '<p>x</p>']);
        }
        $notes = new NoteStats(Period::make('semaine'));
        $kpi = $this->kpi($notes->kpis(), 'Notes');
        $this->assertSame(['2', '+1'], [$kpi['value'], $kpi['delta']['text']], 'Mercredi compris des deux côtés, jeudi 10 exclu.');
        $this->assertSame(['2', '16/12/2026'], array_slice($this->block($notes->blocks(), 'Par client')['rows'][0], 1));

        $agent = Agent::create(['name' => 'Veille', 'trigger_id' => 'trig_x', 'token' => 'faux']);
        foreach (['launched', 'failed'] as $status) {
            AgentRun::create(['agent_id' => $agent->id, 'trigger' => 'manual', 'status' => $status]);
        }
        ActivityLog::create(['agent' => 'Claude', 'action' => 'task_created', 'summary' => 'Essai']);
        $agents = new AgentStats(Period::make('semaine'));
        $this->assertSame('1 sur 2', $this->kpi($agents->kpis(), 'Échecs')['value']);
        $this->assertSame(['Tâche créée', '1'], $this->block($agents->blocks(), 'Écritures par type')['rows'][0]);
        $this->assertSame(['Veille', '2', '1'], array_slice($this->block($agents->blocks(), 'Par agent')['rows'][0], 0, 3));
        $this->get('/statistiques/agents')->assertOk()->assertSee('Agents et Claude')->assertDontSee('faux');
        $this->get('/statistiques/notes')->assertOk()->assertSee('Alpha');
        $this->get('/statistiques/agenda')->assertOk()->assertSee('Aucune donnée');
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
        foreach (['engagements' => 'Reports et motifs', 'projets' => 'Aucun projet ouvert', 'clients' => 'Client test'] as $tab => $text) {
            $this->get('/statistiques/'.$tab)->assertOk()->assertSee($text);
        }
        $this->get('/statistiques?par=xx&le=nimporte')->assertOk();
    }
}
