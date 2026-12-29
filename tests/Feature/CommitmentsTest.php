<?php

namespace Tests\Feature;

use App\Enums\CommitmentLevel;
use App\Enums\TaskTrack;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaskBoard;
use App\Filament\Pages\TaskCommitments;
use App\Filament\Pages\TaskSettings;
use App\Filament\Pages\TaskWeek;
use App\Filament\Support\TaskForm;
use App\Mcp\Servers\GapServer;
use App\Mcp\Tools\ChargeEngagementsTool;
use App\Models\AppSetting;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\PushSubscription;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Commitments\Capacity;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Commitments\Track;
use App\Services\Push\PushSender;
use App\Services\Push\Reminders;
use App\Support\DashboardCards;
use App\Support\FrenchHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.12.0 : engagements clients (date promise, calcul de charge, alertes). */
class CommitmentsTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monday = CarbonImmutable::parse('2027-01-04 09:00'); // un lundi
        $this->travelTo($this->monday);
        Capacity::save(220 / 60, 2); // scénarios à 1 h 40 disponible par jour ; les valeurs par défaut ont leurs tests
    }

    private function useDefaultCapacity(): void
    {
        AppSetting::query()->where('key', Capacity::SETTING)->delete();
        CommitmentPlanner::forget();
    }

    private function commit(string $name, int $daysFromMonday, int $plannedMinutes): Task
    {
        return Task::create(['name' => $name, 'promised_on' => $this->monday->addDays($daysFromMonday)->toDateString(), 'planned_minutes' => $plannedMinutes]);
    }

    public function test_default_capacity_is_eight_hours_minus_two_reserved_hours_and_the_meetings(): void
    {
        $this->useDefaultCapacity();
        $this->assertSame(360, Capacity::dailyMinutes()); // 8 h − 2 h
        $this->assertSame(300, Capacity::dayMinutes(60));
        $this->assertSame(0, Capacity::dayMinutes(400), 'Jamais négatif.');

        // Les anciens réglages (part de production, marge) sont ignorés.
        AppSetting::put(Capacity::SETTING, ['hours_per_day' => 8, 'production_share' => 30, 'margin' => 30]);
        $this->assertSame(360, Capacity::dailyMinutes());
    }

    public function test_internal_time_of_today_uses_the_reserved_time_first(): void
    {
        $this->useDefaultCapacity();
        $internal = Client::create(['name' => 'HC', 'is_internal' => true]);
        $external = Client::create(['name' => 'Camping']);
        $log = fn (Client $client, int $minutes) => TimeEntry::create(['client_id' => $client->id, 'started_at' => $this->monday->subHour(),
            'ended_at' => $this->monday->subHour()->addMinutes($minutes), 'minutes' => $minutes]);
        $today = fn () => CommitmentPlanner::current()->capacity['2027-01-04'];

        $log($internal, 90);
        $this->assertSame(360, $today(), '1 h 30 en interne : dans les 2 h réservées.');
        $log($internal, 60);
        $this->assertSame(330, $today(), '2 h 30 en interne : 30 min de trop.');
        $log($external, 60);
        $this->assertSame(270, $today());
    }

    public function test_less_than_two_hours_of_slack_is_tight(): void
    {
        $this->useDefaultCapacity();
        $task = $this->commit('Aujourd\'hui', 0, 240);
        $this->assertSame(CommitmentLevel::Ok, CommitmentPlanner::current()->item($task)['level']); // 2 h de marge
        $task->update(['planned_minutes' => 250]);
        $this->assertSame(CommitmentLevel::Tight, CommitmentPlanner::current()->item($task)['level']);
    }

    public function test_levels_overload_and_latest_start(): void
    {
        $ok = $this->commit('Large', 11, 120);            // jeudi suivant
        $impossible = $this->commit('Trop gros', 4, 600); // vendredi : 10 h pour 5 × 1 h 40
        $overdue = $this->commit('Oubliée', -3, 60);      // vendredi passé

        $plan = CommitmentPlanner::current();

        $this->assertSame(CommitmentLevel::Overdue, $plan->item($overdue)['level']);
        $this->assertSame(CommitmentLevel::Impossible, $plan->item($impossible)['level']);
        $this->assertSame(160, $plan->overloadMinutes); // 60 + 600 dus d'ici vendredi, pour 500 de capacité
        $this->assertTrue($plan->item($impossible)['start_late']);
        $this->assertSame(CommitmentLevel::Ok, $plan->item($ok)['level']); // 10 jours ouvrés (1 000 min) pour 780 min dues
        $this->assertSame(CommitmentLevel::Overdue, $plan->worst());
        $this->assertSame('Dépassé de 3 j', CommitmentPlanner::countdown($plan->item($overdue)['days_left']));
    }

    public function test_latest_start_is_computed_backwards_and_saved_time_reduces_the_remaining_work(): void
    {
        $task = $this->commit('Site vitrine', 4, 300); // vendredi, 5 h
        $plan = CommitmentPlanner::current();
        $this->assertSame(CommitmentLevel::Ok, $plan->item($task)['level']);
        $this->assertSame('2027-01-06', $plan->item($task)['latest_start']->toDateString()); // mercredi, jeudi, vendredi

        TimeEntry::create(['task_id' => $task->id, 'started_at' => $this->monday->subDays(3), 'ended_at' => $this->monday->subDays(3)->addHours(2), 'minutes' => 120]);
        $this->assertSame(180, CommitmentPlanner::current()->item($task)['remaining']);
        $this->assertSame('2027-01-07', CommitmentPlanner::current()->item($task)['latest_start']->toDateString());
    }

    public function test_an_impossible_engagement_never_steals_the_time_of_a_tenable_one(): void
    {
        $soon = $this->commit('Proche et tenable', 3, 300);   // jeudi : 400 min de capacité d'ici là pour 300
        $late = $this->commit('Lointain et trop gros', 4, 400); // vendredi : 700 dus pour 500

        $plan = CommitmentPlanner::current();
        $this->assertSame(CommitmentLevel::Ok, $plan->item($soon)['level']);
        $this->assertFalse($plan->item($soon)['start_late']);
        $this->assertSame('2027-01-05', $plan->item($soon)['latest_start']->toDateString());
        $this->assertSame(CommitmentLevel::Impossible, $plan->item($late)['level']);
        $this->assertTrue($plan->item($late)['start_late']);
    }

    public function test_french_public_holidays_have_no_capacity(): void
    {
        $this->assertSame('2027-03-28', FrenchHolidays::easter(2027)->toDateString());
        $this->assertTrue(FrenchHolidays::isHoliday(CarbonImmutable::parse('2027-05-06'))); // Ascension
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00'));
        CommitmentPlanner::forget();

        $capacity = CommitmentPlanner::current()->capacity;
        $this->assertSame(0, $capacity['2026-12-25']);
        $this->assertSame(0, $capacity['2027-01-01']);
        $this->assertSame(100, $capacity['2026-12-24']);
    }

    public function test_meetings_reduce_the_capacity_of_their_day(): void
    {
        $this->useDefaultCapacity();
        CalendarEvent::create(['google_id' => 'rdv', 'summary' => 'Atelier client', 'starts_at' => $this->monday->addDay()->setTime(9, 0), 'ends_at' => $this->monday->addDay()->setTime(11, 0), 'all_day' => false]);

        $this->assertSame(240, CommitmentPlanner::current()->capacity['2027-01-05']);
        $this->assertSame(0, CommitmentPlanner::current()->capacity['2027-01-09']); // samedi
    }

    public function test_the_production_meeting_is_part_of_the_reserved_time(): void
    {
        $this->useDefaultCapacity();
        $tuesday = $this->monday->addDay();
        CalendarEvent::create(['google_id' => 'kanban', 'summary' => 'Point kanban HC ', 'starts_at' => $tuesday->setTime(8, 30), 'ends_at' => $tuesday->setTime(8, 50), 'all_day' => false]);
        $this->assertSame(360, CommitmentPlanner::current()->capacity['2027-01-05']);

        CalendarEvent::create(['google_id' => 'autre', 'summary' => 'Point client', 'starts_at' => $tuesday->setTime(10, 0), 'ends_at' => $tuesday->setTime(11, 0), 'all_day' => false]);
        $this->assertSame(300, CommitmentPlanner::current()->capacity['2027-01-05']);

        // La liste se change dans les réglages.
        $this->signIn();
        Livewire::test(TaskSettings::class)->assertSet('reservedMeetings', 'Point Kanban HC')
            ->set('reservedMeetings', "Point client\n\n")->call('saveCapacity')->assertHasNoErrors();
        $this->assertSame(['Point client'], Capacity::settings()['reserved_meetings']);
        $this->assertSame(340, CommitmentPlanner::current()->capacity['2027-01-05']);
    }

    public function test_days_off_have_no_capacity_and_show_in_the_week(): void
    {
        $this->useDefaultCapacity();
        $day = fn (int $n) => $this->monday->startOfDay()->addDays($n);
        // Du mardi au jeudi inclus : Google donne la fin au vendredi (exclue).
        CalendarEvent::create(['google_id' => 'conges', 'summary' => 'CONGES Gérald', 'starts_at' => $day(1), 'ends_at' => $day(4), 'all_day' => true]);
        CalendarEvent::create(['google_id' => 'fred', 'summary' => 'Congés Fred', 'starts_at' => $day(4), 'ends_at' => $day(5), 'all_day' => true]);
        $task = $this->commit('Promis jeudi', 3, 400);

        $plan = CommitmentPlanner::current();
        $this->assertSame([360, 0, 0, 0, 360], array_slice(array_values($plan->capacity), 0, 5));
        $this->assertSame(CommitmentLevel::Impossible, $plan->item($task)['level']);
        $this->assertSame('2027-01-08', CommitmentPlanner::advise(400, null, $task->id)['earliest']->toDateString());

        $this->signIn();
        $html = $this->get(TaskWeek::getUrl(['du' => '2027-01-04']))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, '<span class="gt-day-holiday">Absent</span>'));

        Livewire::test(TaskSettings::class)->assertSet('absences', 'Congés Gérald')
            ->set('absences', '')->call('saveCapacity')->assertHasNoErrors();
        $this->assertSame(360, CommitmentPlanner::current()->capacity['2027-01-05']);
    }

    public function test_an_engagement_without_planned_time_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        Task::create(['name' => 'Sans durée', 'promised_on' => '2027-01-08']);
    }

    public function test_each_change_of_the_promised_date_is_kept_with_its_reason(): void
    {
        $task = $this->commit('Refonte', 4, 120);
        $task->update(['promised_on' => '2027-01-10', 'promise_reason' => 'Renégocié avec le client']);

        $changes = $task->commitmentChanges()->get();
        $this->assertCount(2, $changes);
        $this->assertSame('Reporté de 2 j', $changes[0]->label());
        $this->assertSame('Renégocié avec le client', $changes[0]->reason);
        $this->assertSame('Engagement pris', $changes[1]->label());
    }

    public function test_the_form_requires_planned_time_and_a_reason_to_move_a_promise(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Maquette']);

        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['promised_on' => '2027-01-08'])
            ->callMountedAction()
            ->assertHasActionErrors(['planned_minutes' => 'required']);

        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['promised_on' => '2027-01-08', 'planned_minutes' => '2h'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('2027-01-08', $task->fresh()->promised_on->toDateString());

        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['promised_on' => '2027-01-12'])
            ->callMountedAction()
            ->assertHasActionErrors(['promise_reason' => 'required']);

        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['promised_on' => '2027-01-12', 'promise_reason' => 'Attente des contenus du client'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('Attente des contenus du client', $task->commitmentChanges()->first()->reason);
    }

    public function test_moving_a_card_in_the_week_never_moves_the_promise(): void
    {
        $this->signIn();
        $task = $this->commit('Livraison', 4, 60);

        Livewire::test(TaskWeek::class)->call('moveTo', $task->id, '2027-01-06');

        $task->refresh();
        $this->assertSame('2027-01-06', $task->due_on->toDateString());
        $this->assertSame('2027-01-08', $task->promised_on->toDateString());
        $this->assertSame(TaskTrack::InProduction, $task->track);
    }

    public function test_tasks_to_qualify_are_reviewed_one_by_one(): void
    {
        $this->signIn();
        $one = Task::create(['name' => 'Ancienne échéance', 'due_on' => '2027-01-06']);
        $two = Task::create(['name' => 'Autre échéance', 'due_on' => '2027-01-07']);
        Task::query()->update(['to_qualify' => true]);

        Livewire::test(TaskCommitments::class)->assertSee('À qualifier (2)')
            ->call('notCommitment', $one->id)
            ->assertDontSee('À qualifier (2)');
        $this->assertFalse($one->fresh()->to_qualify);

        $two->update(['promised_on' => '2027-01-08', 'planned_minutes' => 90]);
        $this->assertFalse($two->fresh()->to_qualify);
        $this->assertSame('2027-01-07', $two->fresh()->due_on->toDateString());
    }

    public function test_alerts_on_the_commitments_page_the_task_views_and_the_dashboard(): void
    {
        $user = $this->signIn();
        $client = Client::create(['name' => 'Camping Al Sol']);
        Task::create(['name' => 'Trop gros', 'client_id' => $client->id, 'promised_on' => '2027-01-08', 'planned_minutes' => 600]);

        Livewire::test(TaskCommitments::class)->assertSee('Trop gros')->assertSee('Intenable')->assertSee('1 h 40 de trop');
        $this->get(TaskBoard::getUrl())->assertOk()->assertSee('1 engagement(s) intenable(s)')->assertSee('Voir les engagements');

        // La carte Engagements reste en tête même avec une disposition personnelle qui ne la contient pas.
        DashboardCards::save($user, ['inbox']);
        $this->assertSame(['commitments', 'inbox'], DashboardCards::visible($user));
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Engagements')->assertSee('Trop gros');
    }

    public function test_see_the_commitments_opens_a_window_on_the_task_views(): void
    {
        $this->signIn();
        Task::create(['name' => 'Trop gros', 'promised_on' => '2027-01-08', 'planned_minutes' => 600]);

        // Semaine : fenêtre avec le tableau, le nom ouvre la fiche, et un lien vers la page complète.
        $this->get(TaskWeek::getUrl())->assertOk()
            ->assertSee("\$dispatch('open-modal', { id: 'gap-commitments' })", false)
            ->assertSee("mountAction('editTask'", false)
            ->assertSee('Ouvrir la page Engagements')
            ->assertDontSee('href="'.TaskCommitments::getUrl().'">Voir les engagements', false);

        // Page Engagements : pas de bandeau-lien ni de fenêtre.
        $this->get(TaskCommitments::getUrl())->assertOk()->assertDontSee('Ouvrir la page Engagements');
    }

    public function test_the_week_names_the_client_of_each_promise(): void
    {
        $this->signIn();
        $client = Client::create(['name' => 'Camping Al Sol']);
        Task::create(['name' => 'Point sur les demandes', 'client_id' => $client->id, 'promised_on' => today()->addWeekday()->toDateString(), 'planned_minutes' => 30]);
        Task::create(['name' => 'Sans client', 'promised_on' => today()->addWeekday()->toDateString(), 'planned_minutes' => 30]);

        $this->get(TaskWeek::getUrl(['du' => today()->addWeekday()->startOfWeek()->toDateString()]))->assertOk()
            ->assertSeeHtml('<span class="gt-day-promised-client">(Camping Al Sol)</span>')
            ->assertSee('Sans client')
            ->assertDontSee('Sans client (');
    }

    public function test_capacity_settings_are_saved(): void
    {
        $this->signIn();

        Livewire::test(TaskSettings::class)
            ->set('hoursPerDay', 7)->set('reservedHours', 7)
            ->call('saveCapacity')
            ->assertHasErrors(['reservedHours' => 'lt'])
            ->set('reservedHours', 1.5)
            ->call('saveCapacity')
            ->assertHasNoErrors();

        $this->assertSame(330, Capacity::dailyMinutes()); // 7 h − 1 h 30
    }

    // ---- 0.12.1 : date réaliste, correction des estimations, bilan, notifications, outil Claude ----

    public function test_advice_gives_the_earliest_tenable_date_and_what_a_date_would_break(): void
    {
        $friday = $this->commit('Livraison vendredi', 4, 400); // 400 pour 500 de capacité d'ici vendredi

        // 3 h de plus : le premier jour où tout tient est le lundi suivant (580 dus pour 600 de capacité), serré.
        $advice = CommitmentPlanner::advise(180, CarbonImmutable::parse('2027-01-06'));
        $this->assertSame('2027-01-11', $advice['earliest']->toDateString());
        $this->assertSame(CommitmentLevel::Tight, $advice['earliest_level']);
        $this->assertSame(CommitmentLevel::Ok, $advice['level'], 'Mercredi : 180 pour 300 de capacité, la nouvelle tient…');
        $this->assertSame(['Livraison vendredi'], collect($advice['breaks'])->pluck('name')->all(), 'Et vendredi devient intenable.');
        $this->assertSame(0, Task::query()->where('name', '')->count(), 'Simulation seulement : rien n\'est enregistré.');
        $this->assertSame(CommitmentLevel::Ok, CommitmentPlanner::current()->item($friday)['level']);

        $later = CommitmentPlanner::advise(180, CarbonImmutable::parse('2027-01-15'));
        $this->assertFalse($later['level']->isAlert());
        $this->assertSame([], $later['breaks']);

        // Une tâche déjà engagée est remplacée dans le calcul, pas comptée deux fois.
        $self = CommitmentPlanner::advise(400, CarbonImmutable::parse('2027-01-08'), $friday->id);
        $this->assertSame('2027-01-07', $self['earliest']->toDateString());
        $this->assertSame([], $self['breaks']);
    }

    public function test_a_new_promise_never_worsens_commitments_already_impossible(): void
    {
        $this->commit('Déjà intenable', 2, 400); // mercredi : 400 pour 300

        $advice = CommitmentPlanner::advise(60, CarbonImmutable::parse('2027-01-05'));
        $this->assertSame(['Déjà intenable'], collect($advice['worsens'])->pluck('name')->all(), 'Mardi passe avant et l\'aggrave.');
        $this->assertSame([], $advice['breaks']);
        // Après mercredi, elle ne l'aggrave plus : jeudi, 460 dus pour 400 de capacité, encore intenable ; vendredi, 460 pour 500.
        $this->assertSame('2027-01-08', $advice['earliest']->toDateString());
        $this->assertStringContainsString('elle aggrave « Déjà intenable », déjà intenable', TaskForm::advice(null, 60, CarbonImmutable::parse('2027-01-05'))['text']);
    }

    public function test_the_form_shows_the_advice_before_promising(): void
    {
        $this->commit('Livraison vendredi', 4, 400);
        $line = TaskForm::advice(null, 180, CarbonImmutable::parse('2027-01-06'));
        $this->assertSame('danger', $line['color']);
        $this->assertSame('Attention, promesse intenable : elle rend intenable « Livraison vendredi ». Date tenable au plus tôt : lundi 11/01/2027 (serré).', $line['text']);

        $this->assertSame(['text' => 'Date tenable au plus tôt : lundi 11/01/2027 (serré).', 'color' => 'gray'], TaskForm::advice(null, 180, null));
        $this->assertSame('success', TaskForm::advice(null, 180, CarbonImmutable::parse('2027-01-15'))['color']);
        $this->assertNull(TaskForm::advice(null, null, CarbonImmutable::parse('2027-01-15')), 'Sans temps prévu, pas de conseil.');

        // Le formulaire porte la ligne de conseil.
        $task = Task::create(['name' => 'Nouvelle demande']);
        Livewire::test(TaskCommitments::class)->mountAction('editTask', ['task' => $task->id])
            ->fillForm(['planned_minutes' => '3h', 'promised_on' => '2027-01-06'])->assertHasNoFormErrors();
    }

    public function test_estimates_are_corrected_by_the_real_time_and_the_record_is_kept(): void
    {
        $client = Client::create(['name' => 'Camping']);
        foreach (range(1, 5) as $i) {
            $task = Task::create(['name' => 'Fini '.$i, 'client_id' => $client->id, 'planned_minutes' => 60,
                'promised_on' => $this->monday->subDays(10)->toDateString()]);
            TimeEntry::create(['task_id' => $task->id, 'client_id' => $client->id, 'started_at' => $this->monday->subDays(12),
                'ended_at' => $this->monday->subDays(12)->addMinutes(90), 'minutes' => 90]);
            $this->travelTo($this->monday->subDays($i <= 3 ? 11 : 8)); // 3 tenus, 2 en retard de 2 j
            $task->update(['state' => 'done']);
            $this->travelTo($this->monday);
        }
        Task::query()->where('name', 'Fini 1')->sole()->commitmentChanges()->create(['old_promised_on' => '2026-12-20', 'new_promised_on' => '2026-12-25']);
        CommitmentPlanner::forget();

        $record = Track::record();
        $this->assertSame(['total' => 5, 'kept' => 3, 'kept_first' => 2, 'late' => 2, 'average_delay' => 2.0, 'postponements' => 1], $record);
        $this->assertSame(1.5, Track::factor(), '90 min réelles pour 60 prévues.');

        $open = $this->commit('Ouvert', 4, 100);
        $this->assertSame(150, CommitmentPlanner::current()->item($open)['remaining']);

        Livewire::test(TaskCommitments::class)->assertSee('3 / 5')->assertSee('tenus sans report')->assertSee('2 j en moyenne')
            ->assertSee('le temps réel fait 150 % du temps prévu');

        Livewire::test(TaskSettings::class)->call('toggleCalibration');
        $this->assertFalse(Track::calibrationEnabled());
        $this->assertSame(100, CommitmentPlanner::current()->item($open)['remaining']);
    }

    public function test_morning_point_and_alerts_are_notified_once(): void
    {
        $sender = new class extends PushSender
        {
            public array $sent = [];

            public function send(iterable $subscriptions, array $payload): int
            {
                $this->sent[] = $payload;

                return 1;
            }
        };
        $this->app->instance(PushSender::class, $sender);
        PushSubscription::query()->create(['endpoint_hash' => 'h', 'endpoint' => 'https://push.example/x',
            'public_key' => 'BPub', 'auth_token' => 'auth', 'device' => 'Android']);

        $this->commit('Demain', 1, 60);
        $this->commit('Trop gros', 4, 600);
        $reminders = app(Reminders::class);

        $this->assertSame(2, $reminders->run(), 'À 9 h : le point du matin et l\'alerte de « Trop gros ».');
        $titles = array_column($sender->sent, 'title');
        $this->assertContains('1 engagement en alerte', $titles);
        $this->assertContains('Intenable : Trop gros', $titles);
        $this->assertStringContainsString('Demain : Demain', collect($sender->sent)->firstWhere('title', '1 engagement en alerte')['body']);
        $this->assertSame(0, $reminders->run(), 'Pas deux fois.');

        $this->travelTo($this->monday->setTime(22, 0));
        $this->commit('Autre trop gros', 2, 900);
        CommitmentPlanner::forget();
        $this->assertSame(0, $reminders->run(), 'Pas d\'alerte la nuit.');
    }

    public function test_claude_tool_gives_the_load_and_advice(): void
    {
        $user = $this->signIn();
        $this->commit('Livraison vendredi', 4, 400);

        GapServer::actingAs($user)->tool(ChargeEngagementsTool::class, [])
            ->assertOk()->assertSee('Livraison vendredi')->assertSee('capacite_par_jour_ouvre');

        GapServer::actingAs($user)->tool(ChargeEngagementsTool::class, ['temps_prevu' => '3h', 'date' => '06/01/2027'])
            ->assertOk()->assertSee('11/01/2027')->assertSee('rendrait_intenables');
    }

    /** Engagement placé dans la Semaine, le jour promis. */
    private function commitInWeek(string $name, int $daysFromMonday, int $plannedMinutes): void
    {
        $this->commit($name, $daysFromMonday, $plannedMinutes)
            ->update(['track' => TaskTrack::InProduction, 'due_on' => $this->monday->addDays($daysFromMonday)->toDateString()]);
    }

    public function test_a_promise_due_today_is_amber_unless_it_is_an_alert(): void
    {
        $this->signIn();
        $this->commitInWeek('Point du jour', 0, 10);

        // Tenable : étiquette, liseré et pastille du jour en ambre.
        $this->get(TaskWeek::getUrl())->assertOk()
            ->assertSee('gt-card-promise gt-promise-today', false)
            ->assertSee('gt-card gt-card-commit-today', false)
            ->assertSee('class="gt-day-promised is-today"', false);

        // Serré : ambre aussi, pas l'orange pâle.
        $this->commitInWeek('Presque plein', 0, 80);
        $this->get(TaskWeek::getUrl())->assertOk()
            ->assertSee('gt-card-promise gt-promise-today', false)
            ->assertDontSee('gt-card-promise gt-promise-tight', false);

        // Intenable : reste rouge.
        $this->commitInWeek('Trop gros', 0, 900);
        $this->get(TaskWeek::getUrl())->assertOk()
            ->assertSee('gt-card-promise gt-promise-impossible', false)
            ->assertSee('class="gt-day-promised is-alert"', false)
            ->assertDontSee('class="gt-day-promised is-today"', false);
    }

    public function test_the_dashboard_card_uses_the_same_amber(): void
    {
        $this->signIn();
        $this->commit('Point du jour', 0, 10);
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('gt-card-promise gt-promise-today', false);

        $this->commit('Trop gros', 0, 900);
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('gt-card-promise gt-promise-impossible', false);
    }

    public function test_a_promise_due_later_is_not_amber(): void
    {
        $this->signIn();
        $this->commitInWeek('Plus tard', 3, 10);

        $this->get(TaskWeek::getUrl())->assertOk()
            ->assertSee('gt-card-promise gt-promise-ok', false)
            ->assertDontSee('gt-card-promise gt-promise-today', false)
            ->assertDontSee('class="gt-day-promised is-today"', false);
    }

    public function test_an_overdue_commitment_is_postponed_to_the_first_date_that_holds(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'En retard', 'promised_on' => '2026-12-24', 'due_on' => '2026-12-24', 'planned_minutes' => 150]);
        $fine = $this->commit('Tenable', 10, 30);
        $earliest = CommitmentPlanner::advise(150, null, $task->id)['earliest']->toDateString();
        $this->assertSame('2027-01-05', $earliest, '2 h 30 à 1 h 40 par jour : deux jours.');

        $this->get(TaskCommitments::getUrl())->assertOk()
            ->assertSee("mountAction('postponeTask', { task: {$task->id} })", false)
            ->assertDontSee("mountAction('postponeTask', { task: {$fine->id} })", false);

        $page = Livewire::test(TaskCommitments::class)->mountAction('postponeTask', ['task' => $task->id])
            ->assertActionDataSet(['promised_on' => $earliest])
            ->assertMountedActionModalSee('promis le 24/12/2026')->assertMountedActionModalSee('Promesse tenable');
        $page->callMountedAction()->assertHasActionErrors(['promise_reason' => 'required']);
        $page->setActionData(['promised_on' => '2027-01-03', 'promise_reason' => 'Trop tôt'])->callMountedAction()->assertHasActionErrors(['promised_on']);
        $this->assertSame('2026-12-24', $task->fresh()->promised_on->toDateString());

        $page->setActionData(['promised_on' => $earliest, 'promise_reason' => 'Attente du client'])->callMountedAction()->assertHasNoActionErrors()
            ->assertNotified('Reporté au mardi 05/01/2027 : En retard');
        $task->refresh();
        $this->assertSame([$earliest, '2026-12-24'], [$task->promised_on->toDateString(), $task->due_on->toDateString()], 'Le jour prévu ne bouge pas tout seul.');
        $change = $task->commitmentChanges()->latest('id')->first();
        $this->assertSame(['Reporté de 12 j', 'Attente du client'], [$change->label(), $change->reason]);
        $this->assertFalse(CommitmentPlanner::current()->item($task)['level']->isAlert());
    }

    public function test_postponing_can_move_the_planned_day_and_warns_about_a_bad_date(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Trop gros', 'promised_on' => '2027-01-05', 'due_on' => '2027-01-05', 'planned_minutes' => 600]);
        $this->assertSame(CommitmentLevel::Impossible, CommitmentPlanner::current()->item($task)['level']);

        Livewire::test(TaskWeek::class)->mountAction('postponeTask', ['task' => $task->id])
            ->setActionData(['promised_on' => '2027-01-06'])->assertMountedActionModalSee('Attention, promesse intenable')
            ->setActionData(['promised_on' => '2027-01-15', 'promise_reason' => 'Renégocié', 'move_due' => true])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(['2027-01-15', '2027-01-15'], [$task->fresh()->promised_on->toDateString(), $task->fresh()->due_on->toDateString()]);
    }
}
