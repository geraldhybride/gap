<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Filament\Pages\NotificationSettings;
use App\Models\AgentReport;
use App\Models\AppSetting;
use App\Models\Client;
use App\Models\FeatureRequest;
use App\Models\PushSubscription;
use App\Models\SentNotification;
use App\Models\Task;
use App\Services\Push\Notifier;
use App\Services\Push\PushKeys;
use App\Services\Push\PushSender;
use App\Services\Push\Reminders;
use App\Services\Time\TimeTracker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Étape 7 (0.7.0) : application installable et notifications Web Push (faux envoi : rien ne part chez Google ou Apple). */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private FakePushSender $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = new FakePushSender;
        $this->app->instance(PushSender::class, $this->sender);
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'Europe/Paris'));
    }

    private function device(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): PushSubscription
    {
        return PushSubscription::query()->create(['endpoint_hash' => PushSubscription::hashOf($endpoint), 'endpoint' => $endpoint,
            'public_key' => 'BPub', 'auth_token' => 'auth', 'device' => 'iPhone · Safari']);
    }

    public function test_gap_is_installable(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('GAP', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], implode('x', array_slice(getimagesize(public_path(ltrim($icon['src'], '/'))), 0, 2)));
        }
        $this->assertTrue(collect($manifest['icons'])->contains('purpose', 'maskable'));
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('hors-connexion.html'));
        $this->assertFileExists(public_path('icons/gap-badge-96.png'));

        $this->get('/login')->assertOk()->assertSee('manifest.webmanifest', false)
            ->assertSee('apple-mobile-web-app-capable', false)->assertSee('js/gap/pwa.js', false);
    }

    public function test_a_device_subscribes_once_and_can_leave(): void
    {
        $payload = ['endpoint' => 'https://web.push.apple.com/QWxhZGRpbg', 'keys' => ['p256dh' => 'BKey', 'auth' => 'secret'], 'contentEncoding' => 'aes128gcm'];

        $this->postJson('/notifications/abonnement', $payload)->assertUnauthorized();

        $this->signIn();
        $this->postJson('/notifications/abonnement', $payload, ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Safari/604.1'])
            ->assertOk()->assertJsonPath('device', 'iPhone · Safari');
        $this->postJson('/notifications/abonnement', ['keys' => ['p256dh' => 'BKey2', 'auth' => 's2']] + $payload)->assertOk();
        $this->assertSame(1, PushSubscription::query()->count(), 'Même appareil = même ligne.');
        $this->assertSame('BKey2', PushSubscription::query()->sole()->public_key, 'Clés renouvelées.');

        $this->postJson('/notifications/abonnement', ['endpoint' => 'http://pirate.example/x'] + $payload)->assertStatus(422);

        $this->deleteJson('/notifications/abonnement', ['endpoint' => $payload['endpoint']])->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_a_notification_is_sent_once_and_only_when_wanted(): void
    {
        $notifier = app(Notifier::class);
        $this->assertNull($notifier->notify('report', 'k1', 'Titre', 'Texte'), 'Aucun appareil : rien.');

        $this->device();
        $this->assertSame(1, $notifier->notify('report', 'k1', 'Titre', 'Texte')->delivered);
        $this->assertNull($notifier->notify('report', 'k1', 'Titre', 'Texte'), 'Même clé : jamais deux fois.');

        AppSetting::put(Notifier::SETTING, ['due']);
        $this->assertNull($notifier->notify('report', 'k2', 'Titre', 'Texte'), 'Type coupé.');
        $this->assertNotNull($notifier->notify('test', 'k3', 'Essai', 'Texte'), 'L\'essai passe toujours.');

        $this->assertCount(2, $this->sender->sent);
        $this->assertSame(url('/'), $this->sender->sent[0]['url']);
    }

    public function test_reminders_for_due_late_tasks_and_a_forgotten_timer(): void
    {
        $this->device();
        $client = Client::query()->where('name', 'HC')->sole();
        Task::create(['name' => 'Appeler Carole', 'client_id' => $client->id, 'due_on' => today(), 'due_time' => '10:20']);
        Task::create(['name' => 'Plus tard', 'due_on' => today(), 'due_time' => '15:00']);
        Task::create(['name' => 'Déjà finie', 'state' => TaskState::Done, 'due_on' => today(), 'due_time' => '10:10']);
        Task::create(['name' => 'En retard', 'due_on' => today()->subDays(2)]);

        $reminders = app(Reminders::class);
        $this->assertSame(2, $reminders->run(), 'À 10 h : la tâche de 10 h 20 et le point des retards (8 h à 11 h).');
        $this->assertSame('À 10:20 : Appeler Carole', $this->sender->sent[0]['title']);
        $this->assertSame('HC', $this->sender->sent[0]['body']);
        $this->assertSame('1 tâche en retard', $this->sender->sent[1]['title']);
        $this->assertSame('Et 2 tâches à échéance aujourd\'hui.', $this->sender->sent[1]['body']);
        $this->assertSame(0, $reminders->run(), 'Pas deux fois.');

        $this->travelTo(CarbonImmutable::parse('2026-12-19 08:05', 'Europe/Paris'));
        $this->assertSame(1, $reminders->run());
        $this->assertSame('3 tâches en retard', end($this->sender->sent)['title']);
        $this->assertSame(0, $reminders->run());

        app(TimeTracker::class)->start(Task::query()->first());
        $this->travelTo(CarbonImmutable::parse('2026-12-19 12:30', 'Europe/Paris'));
        $this->assertSame(1, $reminders->run());
        $this->assertSame('Chrono oublié ?', end($this->sender->sent)['title']);
        $this->assertSame(0, $reminders->run());
        $this->assertSame(['due', 'late', 'late', 'timer'], SentNotification::query()->orderBy('id')->pluck('type')->all());
    }

    public function test_an_agent_report_is_notified(): void
    {
        $this->device();
        AgentReport::query()->create(['agent' => 'Veille SEO', 'title' => 'Bilan de la semaine', 'body' => 'Contenu jamais envoyé.']);

        $this->assertSame('Compte rendu : Veille SEO', $this->sender->sent[0]['title']);
        $this->assertSame('Bilan de la semaine', $this->sender->sent[0]['body']);
        $this->assertStringNotContainsString('jamais envoyé', json_encode($this->sender->sent));
    }

    public function test_an_idea_from_claude_is_notified_but_not_one_of_gerald(): void
    {
        $this->device();

        FeatureRequest::create(['title' => 'Idée de Gérald', 'section' => 'general', 'source' => 'app']);
        $this->assertSame([], $this->sender->sent);

        $request = FeatureRequest::create(['title' => 'Exporter les saisies', 'section' => 'time', 'source' => 'claude', 'author' => 'Revue du soir']);
        $this->assertSame('Idée de Revue du soir', $this->sender->sent[0]['title']);
        $this->assertSame('Exporter les saisies', $this->sender->sent[0]['body']);
        $this->assertSame($request->url(), $this->sender->sent[0]['url']);
    }

    public function test_the_settings_screen(): void
    {
        $this->signIn();
        $this->device();

        $this->get('/reglages/notifications')->assertOk()
            ->assertSee('Installer GAP sur le téléphone')->assertSee('iPhone · Safari')
            ->assertSee(PushKeys::publicKey())->assertSee('js/gap/push.js', false);
        $this->assertStringNotContainsString(PushKeys::ensure()['privateKey'], (string) AppSetting::query()->where('key', PushKeys::SETTING)->value('value'));

        Livewire::test(NotificationSettings::class)->callAction('test')->assertNotified('Notification envoyée');
        Livewire::test(NotificationSettings::class)->callAction('types', ['types' => ['due', 'timer']]);
        $this->assertSame(['due', 'timer', 'test'], Notifier::enabledTypes());

        Livewire::test(NotificationSettings::class)->call('removeDevice', PushSubscription::query()->sole()->id);
        $this->assertSame(0, PushSubscription::query()->count());
    }
}

/** Faux envoi Web Push : note les messages, chaque appareil « reçoit ». */
class FakePushSender extends PushSender
{
    public array $sent = [];

    public function send(iterable $subscriptions, array $payload): int
    {
        $this->sent[] = $payload;

        return collect($subscriptions)->count();
    }
}
