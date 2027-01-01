<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Filament\Pages\Connections;
use App\Models\AppSetting;
use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Time\TimeTracker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Client as OAuthClient;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.8.0 : extension Chrome des chronos (client OAuth fixe, API /api/extension, plusieurs chronos, pause). */
class ExtensionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-18 09:00', 'Europe/Paris'));
    }

    private function redirectUri(): string
    {
        return 'https://'.config('gap.extension.chrome_id').'.chromiumapp.org/';
    }

    private function gerald(): User
    {
        return User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']);
    }

    /** Jeton de l'extension pour le compte autorisé, sans passer par le navigateur. */
    private function actAsExtension(?User $user = null): User
    {
        $user ??= $this->gerald();
        Passport::actingAs($user, ['chrono'], 'api', OAuthClient::query()->findOrFail(config('gap.extension.client_id')));

        return $user;
    }

    public function test_the_migration_creates_the_extension_client(): void
    {
        $client = OAuthClient::query()->findOrFail(config('gap.extension.client_id'));
        $this->assertSame('Extension Chrome GAP', $client->name);
        $this->assertSame([$this->redirectUri()], $client->redirect_uris);
        $this->assertFalse($client->confidential());

        // La clé publique du manifeste donne bien cet identifiant d'extension.
        $manifest = json_decode((string) file_get_contents(base_path('extension/manifest.json')), true);
        $hash = substr(hash('sha256', base64_decode($manifest['key'])), 0, 32);
        $this->assertSame(config('gap.extension.chrome_id'), strtr($hash, '0123456789abcdef', 'abcdefghijklmnop'));
    }

    public function test_full_oauth_flow_then_the_api_answers(): void
    {
        $user = $this->gerald();
        $verifier = Str::random(64);
        $query = http_build_query([
            'response_type' => 'code', 'client_id' => config('gap.extension.client_id'), 'redirect_uri' => $this->redirectUri(),
            'scope' => 'chrono', 'state' => 'etat',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);

        $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk()
            ->assertSee('Connecter l&#039;extension Chrome à GAP', false)->assertSee('démarrer, mettre en pause')->assertSee('Autoriser');
        $redirect = $this->post(route('passport.authorizations.approve'), ['state' => 'etat', 'client_id' => config('gap.extension.client_id'), 'auth_token' => session('authToken')])
            ->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($this->redirectUri(), $redirect);
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $params);

        $tokens = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => config('gap.extension.client_id'), 'redirect_uri' => $this->redirectUri(),
            'code' => $params['code'], 'code_verifier' => $verifier,
        ])->assertOk()->json();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $bearer = ['Authorization' => 'Bearer '.$tokens['access_token']];

        $this->getJson('/api/extension/chronos', $bearer)->assertOk()->assertJsonPath('chronos', []);
        $this->assertNotNull(AppSetting::get('extension.last_call'));

        // Le jeton de l'extension n'ouvre pas le connecteur Claude.
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $bearer + ['Accept' => 'application/json, text/event-stream'])->assertForbidden();

        // Renouvellement (l'extension le fait seule quand le jeton d'une heure expire).
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => config('gap.extension.client_id'), 'refresh_token' => $tokens['refresh_token']])
            ->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);

        $this->actingAs($user, 'web')->get('/reglages/connexions')->assertOk()->assertSee('Extension Chrome')
            ->assertSee('gerald@hybride-conseil.fr : autorisée le', false);
        $this->assertSame([], Connections::claudeConnections(), 'L\'extension n\'est pas une connexion de Claude.');
    }

    public function test_the_connector_only_address_cannot_link_the_extension(): void
    {
        config(['gap.connector_emails' => 'gerald.gyss@gmail.com']);
        $gmail = User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald.gyss@gmail.com']);
        $query = http_build_query([
            'response_type' => 'code', 'client_id' => config('gap.extension.client_id'), 'redirect_uri' => $this->redirectUri(),
            'scope' => 'chrono', 'state' => 'etat', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256',
        ]);

        $this->actingAs($gmail)->get('/oauth/authorize?'.$query)->assertOk()->assertSee('Compte non autorisé')->assertDontSee('Autoriser');

        Passport::actingAs($gmail, ['chrono'], 'api', OAuthClient::query()->find(config('gap.extension.client_id')));
        $this->getJson('/api/extension/chronos')->assertForbidden();
    }

    public function test_a_claude_token_or_another_client_is_refused(): void
    {
        $user = $this->gerald();
        Passport::actingAs($user, ['mcp:use'], 'api', OAuthClient::query()->find(config('gap.extension.client_id')));
        $this->getJson('/api/extension/chronos')->assertForbidden();

        $other = OAuthClient::query()->forceCreate(['name' => 'Claude', 'redirect_uris' => ['https://claude.ai/cb'], 'grant_types' => ['authorization_code'], 'revoked' => false]);
        Passport::actingAs($user, ['chrono'], 'api', $other);
        $this->getJson('/api/extension/chronos')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/extension/chronos')->assertUnauthorized();
    }

    public function test_start_pause_resume_and_stop_several_timers(): void
    {
        $this->actAsExtension();
        $client = Client::create(['name' => 'Ludikart']);
        $internal = Client::query()->where('name', 'HC')->sole();
        $task = Task::create(['name' => 'Corriger le menu', 'client_id' => $client->id]);

        $this->postJson('/api/extension/chronos', [])->assertUnprocessable()->assertJsonValidationErrors('client_id');

        $a = $this->postJson('/api/extension/chronos', ['tache_id' => $task->id])->assertCreated()
            ->assertJsonPath('message', 'Chrono démarré : Corriger le menu · Ludikart')
            ->assertJsonPath('chronos.0.tache.nom', 'Corriger le menu')->assertJsonPath('chronos.0.client.nom', 'Ludikart')
            ->assertJsonPath('chronos.0.facturable', true)->json('chronos.0.id');

        $this->travel(10)->minutes();
        $this->postJson('/api/extension/chronos', ['client_id' => $internal->id])->assertCreated()
            ->assertJsonCount(2, 'chronos')->assertJsonPath('chronos.0.libelle', 'HC')->assertJsonPath('chronos.0.tache', null)
            ->assertJsonPath('chronos.0.facturable', false)->assertJsonPath('chronos.1.secondes', 600);

        $this->postJson("/api/extension/chronos/{$a}/pause")->assertOk()->assertJsonPath('chronos.1.en_pause', true);
        $this->travel(30)->minutes();
        $this->getJson('/api/extension/chronos')->assertJsonPath('chronos.1.secondes', 600);
        $this->postJson("/api/extension/chronos/{$a}/reprendre")->assertOk()->assertJsonPath('chronos.1.en_pause', false);

        $this->travel(5)->minutes();
        $this->postJson("/api/extension/chronos/{$a}/arreter", ['note' => 'Menu mobile'])->assertOk()
            ->assertJsonPath('message', 'Arrêté : 15 min, Corriger le menu · Ludikart')->assertJsonCount(1, 'chronos');
        $entry = TimeEntry::query()->findOrFail($a);
        $this->assertSame(15, $entry->minutes);
        $this->assertSame('Menu mobile', $entry->note);

        $this->postJson("/api/extension/chronos/{$a}/pause")->assertNotFound();
        $this->assertCount(1, app(TimeTracker::class)->open());
    }

    public function test_a_forgotten_timer_stops_at_the_given_time(): void
    {
        $this->actAsExtension();
        $entry = app(TimeTracker::class)->start(null, Client::create(['name' => 'Canet']));
        $this->travelTo(CarbonImmutable::parse('2026-12-18 15:00', 'Europe/Paris'));

        $this->getJson('/api/extension/chronos')->assertJsonPath('chronos.0.oublie', true);
        $this->postJson("/api/extension/chronos/{$entry->id}/arreter", ['fin' => '2026-12-18T19:00:00+01:00'])->assertUnprocessable()->assertJsonValidationErrors('fin');
        $this->postJson("/api/extension/chronos/{$entry->id}/arreter", ['fin' => '2026-12-18T08:00:00+01:00'])->assertUnprocessable();
        $this->postJson("/api/extension/chronos/{$entry->id}/arreter", ['fin' => '2026-12-18T10:30:00.000Z'])->assertOk(); // UTC, comme l'envoie l'extension
        $this->assertSame(150, $entry->fresh()->minutes);
        $this->assertSame('2026-12-18 11:30:00', $entry->fresh()->getRawOriginal('ended_at'));
    }

    public function test_open_tasks_and_clients_are_searched(): void
    {
        $this->actAsExtension();
        $ludikart = Client::create(['name' => 'Ludikart']); // HC et Nematis existent déjà (migration)
        Task::create(['name' => 'Corriger le menu', 'client_id' => $ludikart->id]);
        Task::create(['name' => 'Refaire le devis']);
        Task::create(['name' => 'Ancienne', 'client_id' => $ludikart->id, 'state' => TaskState::Done]);

        $this->getJson('/api/extension/taches?q=menu')->assertOk()->assertJsonCount(1, 'taches')->assertJsonPath('taches.0.client.nom', 'Ludikart');
        $this->getJson('/api/extension/taches?q=ludik')->assertJsonCount(1, 'taches');
        $this->getJson('/api/extension/taches?client_id='.$ludikart->id)->assertJsonCount(1, 'taches');
        $this->getJson('/api/extension/taches')->assertJsonCount(2, 'taches');

        $this->getJson('/api/extension/clients')->assertOk()->assertJsonPath('clients.0.nom', 'HC')
            ->assertJsonPath('clients.1.nom', 'Nematis')->assertJsonPath('clients.2.nom', 'Ludikart')->assertJsonPath('clients.2.taches_ouvertes', 1);
        $this->getJson('/api/extension/clients?q=lud')->assertJsonCount(1, 'clients');
    }

    public function test_cutting_the_extension_revokes_its_tokens_only(): void
    {
        $user = $this->gerald();
        $token = $user->tokens()->forceCreate(['id' => Str::random(40), 'client_id' => config('gap.extension.client_id'), 'scopes' => ['chrono'], 'revoked' => false, 'expires_at' => now()->addHour()]);
        $claude = OAuthClient::query()->forceCreate(['name' => 'Claude', 'redirect_uris' => ['https://claude.ai/cb'], 'grant_types' => ['authorization_code'], 'revoked' => false]);
        $kept = $user->tokens()->forceCreate(['id' => Str::random(40), 'client_id' => $claude->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);

        $this->actingAs($user);
        $this->assertCount(1, Connections::extensionConnections());
        Livewire::test(Connections::class)->callAction('extensionRevoke')->assertHasNoActionErrors();

        $this->assertTrue((bool) $token->fresh()->revoked);
        $this->assertFalse((bool) $kept->fresh()->revoked);
        $this->assertSame([], Connections::extensionConnections());
    }

    public function test_the_extension_is_downloaded_from_the_settings(): void
    {
        $this->get(route('extension.download'))->assertRedirect();

        $this->actingAs($this->gerald());
        $this->get('/reglages/connexions')->assertSee('Télécharger l&#039;extension', false);
        $response = $this->get(route('extension.download'))->assertOk()->assertDownload('gap-chronos-0.8.2.zip');

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $this->assertNotFalse($zip->locateName('gap-chronos/manifest.json'));
        $this->assertNotFalse($zip->locateName('gap-chronos/icons/gap-128.png'));
        $this->assertNotFalse($zip->locateName('gap-chronos/popup.js'));
        $zip->close();
    }
}
