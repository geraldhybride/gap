<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Connections;
use App\Filament\Pages\TaskBoard;
use App\Jobs\PushTaskToCalendar;
use App\Jobs\RefreshCalendar;
use App\Models\AppSetting;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

/** Étape 4 (0.4.0) : Google Agenda (connexion, lecture, créneaux des tâches dans les deux sens, notifications). */
class CalendarTest extends TestCase
{
    use RefreshDatabase;

    /** Événements de l'agenda simulé, par identifiant. */
    private array $google = [];

    /** @var list<array{0: string, 1: string, 2: array}> méthode, chemin, corps */
    private array $calls = [];

    private int $next = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 08:00', 'Europe/Paris'));
        $this->fakeGoogle();
    }

    private function fakeGoogle(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            $path = (string) parse_url($url, PHP_URL_PATH);
            $method = $request->method();
            $this->calls[] = [$method, $path, $request->data()];

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'jeton-acces', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'oauth2.googleapis.com/revoke')) {
                return Http::response([]);
            }
            if (str_ends_with($path, '/events/watch')) {
                return Http::response(['resourceId' => 'ressource-'.$this->next++, 'expiration' => (string) (now()->addDays(7)->getTimestampMs())]);
            }
            if (str_ends_with($path, '/channels/stop')) {
                return Http::response([], 204);
            }
            if ($method === 'GET' && str_ends_with($path, '/calendars/primary/events')) {
                return Http::response(['items' => array_values($this->google)]);
            }
            if ($method === 'POST' && str_ends_with($path, '/calendars/primary/events')) {
                $id = 'evt'.$this->next++;
                $this->google[$id] = ['id' => $id, 'htmlLink' => 'https://calendar.google.com/e/'.$id] + $request->data();

                return Http::response($this->google[$id]);
            }
            if (preg_match('#/calendars/primary/events/([^/]+)$#', $path, $m)) {
                $id = rawurldecode($m[1]);
                if (! isset($this->google[$id])) {
                    return Http::response(['error' => ['code' => 404, 'message' => 'Not Found']], 404);
                }

                return match ($method) {
                    'PATCH' => Http::response($this->google[$id] = array_merge($this->google[$id], $request->data())),
                    'DELETE' => (function () use ($id) {
                        unset($this->google[$id]);

                        return Http::response('', 204);
                    })(),
                    default => Http::response($this->google[$id]),
                };
            }

            return Http::response(['error' => ['message' => 'inattendu '.$method.' '.$url]], 500);
        });
    }

    private function connect(): void
    {
        CalendarSettings::connect('jeton-hors-connexion', 'gerald@hybride-conseil.fr');
    }

    private function event(string $id, string $start, string $end, string $summary = 'Rendez-vous', array $extra = []): void
    {
        $this->google[$id] = ['id' => $id, 'status' => 'confirmed', 'summary' => $summary, 'htmlLink' => 'https://calendar.google.com/e/'.$id,
            'start' => ['dateTime' => $start], 'end' => ['dateTime' => $end]] + $extra;
    }

    private function calls(string $method, string $suffix = ''): array
    {
        return array_values(array_filter($this->calls, fn ($c) => $c[0] === $method && str_contains($c[1], '/calendar/v3') && ($suffix === '' || str_contains($c[1], $suffix))));
    }

    public function test_connecting_the_calendar_keeps_only_an_encrypted_offline_token(): void
    {
        $this->signIn();
        $this->event('a1', '2026-12-16T10:00:00+01:00', '2026-12-16T11:00:00+01:00', 'Point Boitaclous');

        $google = (new SocialiteUser)->setRaw(['email_verified' => true])->map(['id' => 'g1', 'email' => 'gerald@hybride-conseil.fr'])
            ->setToken('jeton-acces')->setRefreshToken('jeton-hors-connexion')->setExpiresIn(3600)
            ->setApprovedScopes(['openid', 'https://www.googleapis.com/auth/calendar.events']);
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->withSession(['gap.calendar_connect' => true])->get('/auth/google/callback?code=x&state=y')
            ->assertRedirect(Connections::getUrl());

        $this->assertTrue(CalendarSettings::connected());
        $this->assertSame('jeton-hors-connexion', CalendarSettings::refreshToken());
        $this->assertStringNotContainsString('jeton-hors-connexion', (string) AppSetting::query()->find('calendar.refresh_token')->value);
        $this->assertSame('Point Boitaclous', CalendarEvent::query()->sole()->summary);

        $this->get('/reglages/connexions')->assertOk()->assertSee('connecté (gerald@hybride-conseil.fr)')->assertDontSee('jeton-hors-connexion');
    }

    public function test_another_google_account_or_a_missing_offline_token_is_refused(): void
    {
        $this->signIn();
        foreach ([['autre@exemple.fr', 'jeton'], ['gerald@hybride-conseil.fr', null]] as [$email, $refresh]) {
            $google = (new SocialiteUser)->map(['id' => 'g1', 'email' => $email])->setToken('t')->setRefreshToken($refresh)
                ->setApprovedScopes(['https://www.googleapis.com/auth/calendar.events']);
            $driver = Mockery::mock();
            $driver->shouldReceive('user')->andReturn($google);
            Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

            $this->withSession(['gap.calendar_connect' => true])->get('/auth/google/callback?code=x')->assertRedirect();
            $this->assertFalse(CalendarSettings::connected());
        }
    }

    public function test_connect_page_asks_google_for_offline_calendar_access(): void
    {
        $this->signIn();
        $location = $this->get('/agenda/connexion')->assertRedirect()->headers->get('Location');

        $this->assertStringContainsString('access_type=offline', $location);
        $this->assertStringContainsString('prompt=consent', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/calendar.events'), $location);
        $this->assertTrue(session('gap.calendar_connect'));
    }

    public function test_a_task_slot_is_created_moved_and_removed_in_google(): void
    {
        $this->connect();
        $task = Task::create(['name' => 'Appeler Carole', 'client_id' => Client::create(['name' => 'Bonzom'])->id,
            'due_on' => '2026-12-17', 'due_time' => '14:30', 'calendar_wanted' => true, 'calendar_minutes' => 45]);

        $insert = $this->calls('POST', '/calendars/primary/events');
        $this->assertCount(1, $insert);
        $body = $insert[0][2];
        $this->assertSame('Appeler Carole', $body['summary']);
        $this->assertSame('2026-12-17T14:30:00+01:00', $body['start']['dateTime']);
        $this->assertSame('2026-12-17T15:15:00+01:00', $body['end']['dateTime']);
        $this->assertSame((string) $task->id, $body['extendedProperties']['private']['gap_task']);
        $this->assertStringContainsString('Client : Bonzom', $body['description']);

        $task->refresh();
        $this->assertNotNull($task->calendar_event_id);
        $this->assertSame($task->id, CalendarEvent::query()->sole()->task_id);

        $task->update(['due_time' => '16:00']);
        $patch = $this->calls('PATCH');
        $this->assertCount(1, $patch);
        $this->assertSame('2026-12-17T16:00:00+01:00', $patch[0][2]['start']['dateTime']);

        $id = $task->calendar_event_id;
        $task->update(['calendar_wanted' => false]);
        $this->assertCount(1, $this->calls('DELETE', $id));
        $this->assertNull($task->fresh()->calendar_event_id);
        $this->assertSame(0, CalendarEvent::count());
    }

    public function test_a_slot_moved_in_google_moves_the_task_without_echo(): void
    {
        $this->connect();
        $task = Task::create(['name' => 'Revue', 'due_on' => '2026-12-17', 'due_time' => '09:00', 'calendar_wanted' => true]);
        $id = $task->fresh()->calendar_event_id;
        $this->calls = [];

        // Déplacé dans Google au vendredi 11 h – 12 h 30.
        $this->google[$id]['start'] = ['dateTime' => '2026-12-18T11:00:00+01:00'];
        $this->google[$id]['end'] = ['dateTime' => '2026-12-18T12:30:00+01:00'];

        $result = app(CalendarSync::class)->pull();

        $this->assertSame(1, $result['moved']);
        $task->refresh();
        $this->assertSame('2026-12-18', $task->due_on->toDateString());
        $this->assertSame('11:00', substr((string) $task->due_time, 0, 5));
        $this->assertSame(90, $task->calendar_minutes);
        $this->assertSame([], $this->calls('PATCH'), 'Le déplacement venu de Google ne repart pas vers Google.');
        $this->assertSame([], $this->calls('POST', '/calendars/primary/events'));
    }

    public function test_a_change_made_in_gap_is_not_undone_while_it_waits_to_be_sent(): void
    {
        $this->connect();
        $task = Task::create(['name' => 'Revue', 'due_on' => '2026-12-17', 'due_time' => '09:00', 'calendar_wanted' => true]);
        $id = $task->fresh()->calendar_event_id;

        // Déplacée dans GAP, envoi encore en file quand Google est relu.
        Queue::fake();
        $task->fresh()->update(['due_on' => '2026-12-21']);
        $this->assertSame(0, app(CalendarSync::class)->pull()['moved']);
        $this->assertSame('2026-12-21', $task->fresh()->due_on->toDateString());
        Queue::assertPushed(PushTaskToCalendar::class, 2); // le changement, puis la relance
        $this->assertSame('2026-12-17T09:00:00+01:00', $this->google[$id]['start']['dateTime']);

        // Une fois envoyée, plus rien à relancer, même sans durée choisie.
        app(CalendarSync::class)->pushTask($task->fresh());
        app(CalendarSync::class)->pull();
        Queue::assertPushed(PushTaskToCalendar::class, 2);
        $this->assertSame('2026-12-21T09:00:00+01:00', $this->google[$id]['start']['dateTime']);
    }

    public function test_old_finished_tasks_are_no_longer_read_one_by_one(): void
    {
        $this->connect();
        $make = fn (string $name, string $day) => Task::create(['name' => $name, 'due_on' => $day, 'due_time' => '09:00', 'calendar_wanted' => true])->fresh();
        $old = $make('Ancienne', '2026-10-01');
        $open = $make('Oubliée', '2026-10-02');
        $old->update(['state' => TaskState::Done]);
        $this->google = []; // absentes de la fenêtre et supprimées dans Google
        $this->calls = [];

        app(CalendarSync::class)->pull();

        $this->assertCount(0, $this->calls('GET', $old->calendar_event_id));
        $this->assertCount(1, $this->calls('GET', $open->calendar_event_id));
        $this->assertNotNull($old->fresh()->calendar_event_id);
        $this->assertNull($open->fresh()->calendar_event_id);
    }

    public function test_a_slot_deleted_in_google_unlinks_the_task_and_keeps_its_date(): void
    {
        $this->connect();
        $task = Task::create(['name' => 'Revue', 'due_on' => '2026-12-17', 'due_time' => '09:00', 'calendar_wanted' => true]);
        unset($this->google[$task->fresh()->calendar_event_id]);

        $result = app(CalendarSync::class)->pull();

        $this->assertSame(1, $result['unlinked']);
        $task->refresh();
        $this->assertNull($task->calendar_event_id);
        $this->assertFalse($task->calendar_wanted);
        $this->assertSame('2026-12-17', $task->due_on->toDateString());
    }

    public function test_pull_keeps_the_window_and_forgets_deleted_events(): void
    {
        $this->connect();
        $this->event('a1', '2026-12-16T10:00:00+01:00', '2026-12-16T11:00:00+01:00', 'Point Boitaclous', ['location' => 'Perpignan']);
        $this->google['jour'] = ['id' => 'jour', 'summary' => 'Congés', 'start' => ['date' => '2026-12-24'], 'end' => ['date' => '2026-12-26']];
        $this->google['annule'] = ['id' => 'annule', 'status' => 'cancelled'];

        app(CalendarSync::class)->pull();
        $this->assertSame(2, CalendarEvent::count());
        $leave = CalendarEvent::query()->where('google_id', 'jour')->sole();
        $this->assertTrue($leave->all_day);
        $this->assertSame('Journée', $leave->timeLabel());

        unset($this->google['a1']);
        app(CalendarSync::class)->pull();
        $this->assertSame(['jour'], CalendarEvent::query()->pluck('google_id')->all());
        $this->assertTrue(CalendarSettings::lastSync()['ok']);
    }

    public function test_week_view_and_home_show_the_appointments(): void
    {
        $this->signIn();
        $this->connect();
        $this->event('a1', '2026-12-15T10:00:00+01:00', '2026-12-15T11:00:00+01:00', 'Point Boitaclous');
        Task::create(['name' => 'Tâche avec créneau', 'track' => TaskTrack::InProduction, 'due_on' => '2026-12-16', 'due_time' => '15:00', 'calendar_wanted' => true]);
        app(CalendarSync::class)->pull();

        $this->get('/taches/semaine')->assertOk()->assertSee('Point Boitaclous')->assertSee('10:00 – 11:00')
            ->assertSee('Tâche avec créneau')->assertSee('Créneau dans Google Agenda');
        $this->get('/')->assertOk()->assertSee('Agenda du jour')->assertSee('Point Boitaclous');
    }

    public function test_task_form_offers_the_slot_only_when_connected_and_needs_a_time(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Sans agenda']);

        Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $task->id])->assertFormFieldDoesNotExist('calendar_wanted');

        $this->connect();
        Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['calendar_wanted' => true, 'due_on' => '2026-12-17', 'due_time' => null])
            ->callMountedAction()
            ->assertHasActionErrors(['due_time']);

        Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['calendar_wanted' => true, 'due_on' => '2026-12-17', 'due_time' => '10:00', 'calendar_minutes' => 30])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertNotNull($task->fresh()->calendar_event_id);
        $this->assertSame(30, $task->fresh()->calendar_minutes);
    }

    public function test_google_notifications_need_the_channel_token(): void
    {
        Queue::fake();
        $this->connect();
        URL::forceRootUrl('https://g.hybride.app');
        URL::forceScheme('https');
        app(CalendarSync::class)->ensureChannel();
        $channel = CalendarSettings::channel();
        $watch = $this->calls('POST', '/events/watch')[0][2];
        $this->assertSame('https://g.hybride.app/webhooks/google-agenda', $watch['address']);
        $this->assertSame(hash('sha256', $watch['token']), $channel['token_hash']);

        $this->post('/webhooks/google-agenda', [], ['X-Goog-Channel-ID' => $channel['id'], 'X-Goog-Channel-Token' => 'faux'])->assertForbidden();
        $this->post('/webhooks/google-agenda', [], ['X-Goog-Channel-ID' => $channel['id'], 'X-Goog-Channel-Token' => $watch['token'], 'X-Goog-Resource-State' => 'sync'])->assertNoContent();
        Queue::assertNothingPushed();

        $this->post('/webhooks/google-agenda', [], ['X-Goog-Channel-ID' => $channel['id'], 'X-Goog-Channel-Token' => $watch['token'], 'X-Goog-Resource-State' => 'exists'])->assertNoContent();
        Queue::assertPushed(RefreshCalendar::class);
    }

    public function test_channel_is_renewed_before_it_expires_and_the_old_one_stopped(): void
    {
        $this->connect();
        URL::forceRootUrl('https://g.hybride.app');
        URL::forceScheme('https');
        $sync = app(CalendarSync::class);

        $sync->ensureChannel();
        $first = CalendarSettings::channel();
        $sync->ensureChannel();
        $this->assertSame($first['id'], CalendarSettings::channel()['id'], 'Encore valable : gardé.');

        $this->travel(6)->days();
        $sync->ensureChannel();
        $this->assertNotSame($first['id'], CalendarSettings::channel()['id']);
        $stop = $this->calls('POST', '/channels/stop');
        $this->assertSame($first['id'], $stop[0][2]['id']);

        $this->artisan('agenda:sync')->assertSuccessful();
    }

    public function test_disconnecting_revokes_access_and_forgets_local_copies(): void
    {
        $this->signIn();
        $this->connect();
        $task = Task::create(['name' => 'Revue', 'due_on' => '2026-12-17', 'due_time' => '09:00', 'calendar_wanted' => true]);

        Livewire::test(Connections::class)->callAction('calendarDisconnect');

        $this->assertFalse(CalendarSettings::connected());
        $this->assertSame(0, CalendarEvent::count());
        $this->assertNull($task->fresh()->calendar_event_id);
        $this->assertNotEmpty(array_filter($this->calls, fn ($c) => str_contains($c[1], '/revoke')));
    }

    public function test_nothing_is_sent_while_the_calendar_is_not_connected(): void
    {
        Task::create(['name' => 'Sans agenda', 'due_on' => '2026-12-17', 'due_time' => '09:00', 'calendar_wanted' => true]);
        $this->artisan('agenda:sync')->assertSuccessful();

        $this->assertSame([], $this->calls);
    }
}
