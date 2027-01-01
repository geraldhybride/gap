<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Models\AppSetting;
use App\Models\CalendarEvent;
use App\Models\PushSubscription;
use App\Models\SentNotification;
use App\Models\Task;
use App\Models\User;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Commitments\Track;
use App\Services\Push\Notifier;
use App\Services\Push\PushSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** 0.21.2 : mêmes chiffres partout, liens de l'accueil, réglages lus une fois. */
class ConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'Europe/Paris')); // lundi
        $this->actingAs(User::factory()->create());
    }

    public function test_settings_are_read_once_per_request_and_stay_fresh(): void
    {
        config(['cache.default' => 'database']);
        AppSetting::put('essai', 1);
        DB::enableQueryLog();
        foreach (range(1, 20) as $i) {
            $this->assertSame(1, AppSetting::get('essai'));
        }
        $this->assertLessThan(6, count(DB::getQueryLog()));
        AppSetting::put('essai', 2);
        $this->assertSame(2, AppSetting::get('essai'));
    }

    public function test_overlapping_appointments_are_counted_once_in_the_capacity(): void
    {
        $free = CommitmentPlanner::current()->capacity['2027-01-05'];
        foreach ([['a', '09:00', '11:00'], ['b', '10:00', '12:00'], ['c', '10:30', '10:45']] as [$id, $from, $to]) {
            CalendarEvent::create(['google_id' => $id, 'summary' => 'Client', 'starts_at' => "2027-01-05 $from", 'ends_at' => "2027-01-05 $to", 'all_day' => false]);
        }
        $this->assertSame($free - 180, CommitmentPlanner::current()->capacity['2027-01-05']);
    }

    public function test_a_finished_task_stays_finished_once_archived(): void
    {
        $done = Task::create(['name' => 'Livrée', 'state' => TaskState::Done, 'planned_minutes' => 60]);
        $closed = $done->closed_at;
        $this->travel(2)->days();
        $done->update(['state' => TaskState::Archived]);
        $this->assertTrue($closed->equalTo($done->fresh()->closed_at));
        $this->assertSame(1, Track::closedBetween(CarbonImmutable::today()->subDays(30))->count());

        $dropped = Task::create(['name' => 'Abandonnée']);
        $dropped->update(['state' => TaskState::Archived]);
        $this->assertNull($dropped->fresh()->closed_at);
        $done->update(['state' => TaskState::InProgress]);
        $this->assertNull($done->fresh()->closed_at, 'Rouverte : plus de date de fin.');
    }

    public function test_home_links_open_the_list_they_announce(): void
    {
        $make = fn (string $name, array $more) => Task::create(['name' => $name] + $more);
        $late = $make('Retard', ['due_on' => '2027-01-02']);
        $today = $make('Jour', ['due_on' => '2027-01-04']);
        $next = $make('Bientôt', ['due_on' => '2027-01-08']);
        $far = $make('Loin', ['due_on' => '2027-02-08']);
        $state = $make('Attente état', ['state' => TaskState::Waiting]);
        $track = $make('Attente suivi', ['track' => TaskTrack::Waiting]);

        $all = collect([$late, $today, $next, $far, $state, $track]);
        $data = (fn () => $this->getViewData())->call(Livewire::test(Dashboard::class)->instance());
        foreach (['focusUrl' => [$late, $today], 'upcomingUrl' => [$next], 'waitingUrl' => [$state, $track]] as $key => $expected) {
            session()->forget(array_keys(session()->all()['tables'] ?? []));
            parse_str((string) parse_url($data[$key], PHP_URL_QUERY), $query);
            Livewire::withQueryParams($query)->test(ManageTasks::class)->assertCanSeeTableRecords($expected)
                ->assertCanNotSeeTableRecords($all->reject(fn (Task $t) => in_array($t, $expected, true)));
        }
    }

    public function test_a_notification_that_could_not_leave_is_tried_again(): void
    {
        PushSubscription::query()->forceCreate(['endpoint' => 'https://push.example/1', 'endpoint_hash' => 'x', 'public_key' => 'k', 'auth_token' => 't']);
        $this->app->instance(PushSender::class, new class extends PushSender
        {
            public bool $down = true;

            public function send(iterable $subscriptions, array $payload): int
            {
                return $this->down ? throw new RuntimeException('réseau') : 1;
            }
        });
        $this->assertNull(app(Notifier::class)->notify('test', 'essai', 'Titre', 'Texte'));
        $this->assertSame(0, SentNotification::query()->count());
        app(PushSender::class)->down = false;
        $this->assertSame(1, app(Notifier::class)->notify('test', 'essai', 'Titre', 'Texte')->delivered);
    }
}
