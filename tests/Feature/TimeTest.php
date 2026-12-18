<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Filament\Pages\TaskBoard;
use App\Filament\Pages\TimeReport;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Filament\Resources\TimeEntries\Pages\ManageTimeEntries;
use App\Livewire\RunningTimer;
use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Time\TimeStats;
use App\Services\Time\TimeTracker;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Étape 3 (0.3.0) : chrono, saisies à la main, touch time, lead time, totaux. */
class TimeTest extends TestCase
{
    use RefreshDatabase;

    private function client(bool $internal = false): Client
    {
        return Client::create(['name' => $internal ? 'Interne test' : 'Client test', 'is_internal' => $internal]);
    }

    public function test_durations_are_read_and_written_in_french(): void
    {
        $this->assertSame(90, Duration::parse('1h30'));
        $this->assertSame(90, Duration::parse('1 h 30'));
        $this->assertSame(135, Duration::parse('2:15'));
        $this->assertSame(45, Duration::parse('45'));
        $this->assertSame(45, Duration::parse('45 min'));
        $this->assertSame(90, Duration::parse('1,5h'));
        $this->assertSame(120, Duration::parse('2h'));
        $this->assertNull(Duration::parse('beaucoup'));
        $this->assertSame('45 min', Duration::format(45));
        $this->assertSame('1 h 05', Duration::format(65));
        $this->assertSame('3 j 4 h', Duration::long(3 * 1440 + 250));
    }

    public function test_several_timers_run_together_and_billable_follows_the_client(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00'));
        $tracker = app(TimeTracker::class);
        $first = Task::create(['name' => 'Première', 'client_id' => $this->client()->id]);
        $second = Task::create(['name' => 'Seconde', 'client_id' => $this->client(true)->id]);

        $a = $tracker->start($first);
        $this->assertTrue($a->billable);

        $this->travel(25)->minutes();
        $b = $tracker->start($second);
        $this->assertFalse($b->billable);
        $this->assertSame($second->client_id, $b->client_id);
        $this->assertSame(2, TimeEntry::query()->running()->count(), 'Le premier chrono continue.');
        $this->assertSame([$b->id, $a->id], $tracker->open()->pluck('id')->all());

        // Relancer une tâche qui a déjà son chrono ne l'ouvre pas deux fois.
        $this->assertSame($a->id, $tracker->start($first)->id);
        $this->assertSame(2, TimeEntry::query()->running()->count());

        $this->travel(10)->minutes();
        $tracker->stop($b);
        $tracker->stop($a->fresh());
        $this->assertCount(0, $tracker->open());
        $this->assertSame(35, $first->touchMinutes(), 'Les chronos se cumulent.');
        $this->assertSame(10, $second->touchMinutes());
    }

    public function test_pauses_are_taken_out_of_the_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00'));
        $tracker = app(TimeTracker::class);
        $task = Task::create(['name' => 'Avec pauses', 'client_id' => $this->client()->id]);
        $entry = $tracker->start($task);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:20'));
        $tracker->pause($entry);
        $this->assertTrue($entry->fresh()->isPaused());
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00'));
        $this->assertSame(20 * 60, $entry->fresh()->activeSeconds(), 'Le temps ne court pas pendant la pause.');

        $tracker->start($task); // relancer la tâche reprend son chrono
        $this->assertFalse($entry->fresh()->isPaused());
        $this->assertSame(40 * 60, $entry->fresh()->paused_seconds);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:15'));
        $tracker->pause($entry->fresh());
        $this->travelTo(CarbonImmutable::parse('2026-12-14 11:00'));
        $tracker->stop($entry->fresh(), note: 'Maquette');

        $entry->refresh();
        $this->assertSame(35, $entry->minutes, '20 min + 15 min, pauses retirées.');
        $this->assertSame('10:15', $entry->ended_at->format('H:i'), 'En pause, il s\'arrête au début de la pause.');
        $this->assertNull($entry->paused_at);
        $this->assertSame('Maquette', $entry->note);
    }

    public function test_forgotten_timer_is_flagged_and_stopped_at_the_chosen_time(): void
    {
        $this->signIn();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00'));
        $task = Task::create(['name' => 'Oubliée', 'client_id' => $this->client()->id]);
        $entry = app(TimeTracker::class)->start($task);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00'));
        $this->assertFalse($entry->fresh()->isForgotten());
        $this->travelTo(CarbonImmutable::parse('2026-12-14 13:30'));
        $this->assertTrue($entry->fresh()->isForgotten());

        $this->get('/')->assertSee('Chrono oublié ?');

        Livewire::test(RunningTimer::class)
            ->call('stop', $entry->id)
            ->assertActionMounted('stopAt')
            ->setActionData(['ended_at' => '2026-12-14 11:00'])
            ->callMountedAction();

        $this->assertSame(120, $entry->fresh()->minutes);
        $this->assertCount(0, app(TimeTracker::class)->open());
    }

    public function test_a_paused_timer_left_until_the_next_day_is_forgotten_and_stops_at_its_pause(): void
    {
        $this->signIn();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 17:00'));
        $entry = app(TimeTracker::class)->start(Task::create(['name' => 'Veille', 'client_id' => $this->client()->id]));
        $this->travelTo(CarbonImmutable::parse('2026-12-14 17:45'));
        app(TimeTracker::class)->pause($entry);

        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:00'));
        $this->assertFalse($entry->fresh()->isForgotten(), 'En pause, pas de limite d\'heures le jour même.');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 08:30'));
        $this->assertTrue($entry->fresh()->isForgotten());

        Livewire::test(RunningTimer::class)->call('stop', $entry->id)->assertActionNotMounted('stopAt');
        $this->assertSame(45, $entry->fresh()->minutes);
    }

    public function test_top_bar_lists_pauses_resumes_and_stops_every_open_timer(): void
    {
        $this->signIn();
        $one = app(TimeTracker::class)->start(Task::create(['name' => 'Rapide', 'client_id' => $this->client()->id]));
        $two = app(TimeTracker::class)->start(null, $this->client(true));

        Livewire::test(RunningTimer::class)->assertSee('Interne test')->assertSee('+1')->assertSee('2 chronos ouverts')->assertSee('Rapide')
            ->call('pause', $two->id)->assertDispatched('gap-timer-changed')
            ->assertSee('Rapide'); // le chrono en marche passe devant
        $this->assertTrue($two->fresh()->isPaused());

        Livewire::test(RunningTimer::class)->call('resume', $two->id)->call('stop', $one->id)->assertDispatched('gap-timer-changed');
        $this->assertFalse($two->fresh()->isPaused());
        $this->assertSame(1, $one->fresh()->minutes);
        $this->assertSame([$two->id], app(TimeTracker::class)->open()->pluck('id')->all());
    }

    public function test_timer_starts_from_the_task_list_and_the_board(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Depuis la liste', 'client_id' => $this->client()->id]);

        Livewire::test(ManageTasks::class)->callTableAction('startTimer', $task)->assertDispatched('gap-timer-changed');
        $this->assertSame([$task->id], app(TimeTracker::class)->open()->pluck('task_id')->all());

        $other = Task::create(['name' => 'Depuis le kanban']);
        Livewire::test(TaskBoard::class)->call('startTimer', $other->id);
        $this->assertSame([$other->id, $task->id], app(TimeTracker::class)->open()->pluck('task_id')->all());
    }

    public function test_manual_time_from_a_task_and_from_the_time_screen(): void
    {
        $this->signIn();
        $client = $this->client();
        $task = Task::create(['name' => 'Saisie', 'client_id' => $client->id]);

        Livewire::test(ManageTasks::class)
            ->callTableAction('logTime', $task, ['day' => today()->toDateString(), 'duration' => '1h30', 'billable' => true, 'note' => 'Appel'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(90, $task->touchMinutes());

        Livewire::test(TaskBoard::class)
            ->mountAction('logTime', ['task' => $task->id])
            ->setActionData(['day' => today()->toDateString(), 'duration' => '15', 'billable' => false])
            ->callMountedAction();
        $this->assertSame(105, $task->touchMinutes());

        Livewire::test(ManageTimeEntries::class)
            ->callAction('logTime', ['client_id' => $client->id, 'day' => today()->toDateString(), 'duration' => '2:00', 'billable' => true])
            ->assertHasNoActionErrors();
        $this->assertSame(3, TimeEntry::count());
        $this->assertSame(225, (int) $client->timeEntries()->sum('minutes'));

        Livewire::test(ManageTimeEntries::class)
            ->callAction('logTime', ['client_id' => $client->id, 'day' => today()->toDateString(), 'duration' => 'beaucoup', 'billable' => true])
            ->assertHasActionErrors(['duration']);
    }

    public function test_editing_a_duration_moves_the_end(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'À corriger', 'client_id' => $this->client()->id]);
        $entry = app(TimeTracker::class)->log($task, null, CarbonImmutable::today(), 30, startTime: '09:00');

        Livewire::test(ManageTimeEntries::class)
            ->callTableAction('edit', $entry, ['duration' => '45', 'started_at' => $entry->started_at->format('Y-m-d H:i'), 'billable' => true])
            ->assertHasNoTableActionErrors();

        $this->assertSame(45, $entry->fresh()->minutes);
        $this->assertSame('09:45', $entry->fresh()->ended_at->format('H:i'));
    }

    public function test_totals_by_client_with_billable_share_and_flow_ratio(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 18:00'));
        $tracker = app(TimeTracker::class);
        $paying = $this->client();
        $internal = $this->client(true);
        $task = Task::create(['name' => 'Livrée', 'client_id' => $paying->id]);
        $task->created_at = CarbonImmutable::parse('2026-12-14 08:00');
        $task->save();

        $tracker->log($task, null, CarbonImmutable::parse('2026-12-14'), 120);
        $tracker->log(null, $internal, CarbonImmutable::parse('2026-12-15'), 60);
        $tracker->log(null, $paying, CarbonImmutable::parse('2026-12-07'), 30); // semaine d'avant
        $task->update(['state' => TaskState::Done]);

        $stats = new TimeStats(...TimeStats::period('semaine', CarbonImmutable::today()));
        $totals = $stats->totals();
        $this->assertSame(180, $totals['minutes']);
        $this->assertSame(120, $totals['billable']);
        $this->assertEqualsWithDelta(2 / 3, $totals['share'], 0.001);

        $byClient = $stats->byClient();
        $this->assertSame('Client test', $byClient[0]['client']->name);
        $this->assertSame(120, $byClient[0]['minutes']);

        $series = $stats->series('semaine');
        $this->assertCount(7, $series);
        $this->assertSame(120, $series[0]['minutes']);
        $this->assertSame(60, $series[1]['minutes']);

        $flow = $stats->flow();
        $this->assertSame(1, $flow['tasks']);
        $this->assertSame(120, $flow['touch']);
        $this->assertSame(58 * 60, $flow['lead']);
        $this->assertEqualsWithDelta(120 / (58 * 60), $flow['ratio'], 0.0001);

        // Décembre 2026 commence un mardi : 1-6, 7-13, 14-20, 21-27, 28-31.
        $this->assertCount(5, (new TimeStats(...TimeStats::period('mois', CarbonImmutable::today())))->series('mois'));
        $this->assertSame(150, TimeStats::forClient($paying)['month']['minutes']);
        $this->assertSame(150, TimeStats::forClient($paying)['month']['billable']);
        $this->assertSame(60, TimeStats::forClient($internal)['year']['minutes']);
    }

    public function test_time_screens_open_and_remember_the_unit(): void
    {
        $user = $this->signIn();
        $client = $this->client();
        app(TimeTracker::class)->log(null, $client, CarbonImmutable::today(), 75);

        $this->get('/temps')->assertOk()->assertSee('1 h 15')->assertSee('Client test');
        $this->get('/temps/saisies')->assertOk()->assertSee('Client test');
        $this->get('/clients/'.$client->id)->assertOk()->assertSee('Temps passé ce mois-ci')->assertSee('1 h 15');
        $this->get('/')->assertOk()->assertSee('Temps passé aujourd');

        Livewire::test(TimeReport::class)->set('unit', 'mois')->call('shift', -1)->assertSet('day', fn ($day) => $day !== null)
            ->call('shift', 1)->assertSet('day', null);
        $this->assertSame('mois', $user->fresh()->preference('time.unit'));
    }
}
