<?php

namespace Tests\Feature;

use App\Enums\CommitmentLevel;
use App\Enums\TaskTrack;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaskBoard;
use App\Filament\Pages\TaskCommitments;
use App\Filament\Pages\TaskSettings;
use App\Filament\Pages\TaskWeek;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Commitments\Capacity;
use App\Services\Commitments\CommitmentPlanner;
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
        CommitmentPlanner::forget();
    }

    private function commit(string $name, int $daysFromMonday, int $plannedMinutes): Task
    {
        return Task::create(['name' => $name, 'promised_on' => $this->monday->addDays($daysFromMonday)->toDateString(), 'planned_minutes' => $plannedMinutes]);
    }

    public function test_default_capacity_is_eight_hours_thirty_percent_and_thirty_percent_margin(): void
    {
        $this->assertSame(100, Capacity::dailyMinutes()); // 8 h × 0,30 × 0,70 = 1 h 40
        $this->assertSame(84, Capacity::dayMinutes(360)); // 6 h de rendez-vous : (8 h − 6 h) × 0,70
        $this->assertSame(100, Capacity::dayMinutes(60));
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
        CalendarEvent::create(['google_id' => 'rdv', 'summary' => 'Atelier client', 'starts_at' => $this->monday->addDay()->setTime(9, 0), 'ends_at' => $this->monday->addDay()->setTime(15, 0), 'all_day' => false]);

        $this->assertSame(84, CommitmentPlanner::current()->capacity['2027-01-05']);
        $this->assertSame(0, CommitmentPlanner::current()->capacity['2027-01-09']); // samedi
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

    public function test_capacity_settings_are_saved(): void
    {
        $this->signIn();

        Livewire::test(TaskSettings::class)
            ->set('productionShare', 50)
            ->call('saveCapacity')
            ->assertHasNoErrors();

        $this->assertSame(168, Capacity::dailyMinutes()); // 8 h × 0,50 × 0,70
    }
}
