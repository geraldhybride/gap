<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Connections;
use App\Filament\Resources\AgentReports\Pages\ManageAgentReports;
use App\Mcp\Tools\StatistiquesTool;
use App\Models\ActivityLog;
use App\Models\AgentReport;
use App\Models\Client;
use App\Models\FeatureRequest;
use App\Models\Objective;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Time\TimeTracker;
use App\Support\AppVersion;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Client as OAuthClient;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use Tests\TestCase;

/** Étape 5 (0.5.0) : connecteur Claude (OAuth Passport, serveur MCP en lecture et en écriture, journal, comptes rendus). */
class ClaudeConnectorTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Europe/Paris'));
    }

    private function rpc(array $message, array $headers = [])
    {
        return $this->postJson('/mcp', $message, ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-11-25'] + $headers);
    }

    private function tool(string $tool, array $arguments = []): array
    {
        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]])->assertOk();
        $result = $response->json('result');
        $text = $result['content'][0]['text'] ?? '';

        return ['error' => (bool) ($result['isError'] ?? false), 'text' => $text, 'data' => json_decode($text, true)];
    }

    /** Jeton de portée mcp:use pour le compte autorisé, sans passer par le navigateur. */
    private function actAsClaude(?User $user = null): User
    {
        $user ??= User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']);
        Passport::actingAs($user, ['mcp:use'], 'api');

        return $user;
    }

    public function test_discovery_and_registration_are_open_to_claude(): void
    {
        config(['gap.country_filter.enabled' => true]);

        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()
            ->assertJsonPath('resource', url('/mcp'))
            ->assertJsonPath('scopes_supported.0', 'mcp:use');
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'));

        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'claude-ai', 'version' => '1']]])
            ->assertUnauthorized();
        $this->assertStringContainsString('resource_metadata=', (string) $response->headers->get('WWW-Authenticate'));

        $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::CALLBACK]])->assertCreated();
        $this->postJson('/oauth/register', ['client_name' => 'Pirate', 'redirect_uris' => ['https://pirate.example/cb']])->assertStatus(400);
    }

    public function test_full_oauth_flow_with_google_session_consent_and_pkce(): void
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', [self::CALLBACK], confidential: false);
        $user = User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']);
        $verifier = Str::random(64);
        $query = http_build_query([
            'response_type' => 'code', 'client_id' => $client->getKey(), 'redirect_uri' => self::CALLBACK, 'scope' => 'mcp:use', 'state' => 'etat',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);

        $this->get('/oauth/authorize?'.$query)->assertRedirect(Filament::getPanel('app')->getLoginUrl());
        $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk()->assertSee('Connecter Claude à GAP')->assertSee('Autoriser');

        $redirect = $this->post(route('passport.authorizations.approve'), ['state' => 'etat', 'client_id' => $client->getKey(), 'auth_token' => session('authToken')])
            ->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $params);

        $tokens = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client->getKey(), 'redirect_uri' => self::CALLBACK,
            'code' => $params['code'], 'code_verifier' => $verifier,
        ])->assertOk()->json();
        $this->assertEqualsWithDelta(3600, $tokens['expires_in'], 10); // secondes passées pendant le test
        $this->assertNotEmpty($tokens['refresh_token']);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $bearer = ['Authorization' => 'Bearer '.$tokens['access_token']];

        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'claude-ai', 'version' => '1']]], $bearer)
            ->assertOk()->assertJsonPath('result.serverInfo.name', 'GAP')->assertJsonPath('result.serverInfo.version', AppVersion::number());

        $tools = collect($this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $bearer)->assertOk()->json('result.tools'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['agenda', 'charge_engagements', 'creer_demande', 'creer_tache', 'deposer_compte_rendu', 'fiche_tache', 'lister_clients', 'lister_demandes', 'lister_objectifs', 'lister_projets', 'lister_taches', 'modifier_tache', 'saisir_temps', 'statistiques', 'temps_passe'], $tools);

        $this->rpc(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'creer_tache', 'arguments' => ['nom' => 'Rappeler Carole']]], $bearer)->assertOk();
        $log = ActivityLog::query()->sole();
        $this->assertSame('Claude', $log->agent, 'Agent = nom du client OAuth quand aucun agent n\'est donné.');
        $this->assertSame('Claude', $log->oauth_client);

        $this->actingAs($user, 'web')->get('/reglages/connexions')->assertOk()->assertSee('/mcp')->assertSee('Claude (gerald@hybride-conseil.fr) : autorisé le');
    }

    public function test_a_connector_address_links_claude_then_its_session_is_closed(): void
    {
        config(['gap.connector_emails' => 'gerald.gyss@gmail.com']);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', [self::CALLBACK], confidential: false);
        $verifier = Str::random(64);
        $url = '/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client->getKey(), 'redirect_uri' => self::CALLBACK, 'scope' => 'mcp:use', 'state' => 'etat',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);

        // Déjà connecté avec l'adresse principale : « Utiliser une autre adresse » redemande la connexion.
        $this->actingAs(User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']));
        $this->get($url)->assertOk()->assertSee('Utiliser une autre adresse')->assertSee('prompt=login', false);
        $this->get($url.'&prompt=login')->assertRedirect(Filament::getPanel('app')->getLoginUrl());
        $this->assertGuest('web');

        // Google propose alors tous les comptes.
        config(['services.google.client_id' => 'x', 'services.google.client_secret' => 'y', 'services.google.redirect' => url('/auth/google/callback')]);
        $google = $this->get('/auth/google/redirect')->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com', $google);
        $this->assertStringNotContainsString('hd=', $google);

        $driver = \Mockery::mock();
        $driver->shouldReceive('user')->andReturn((new \Laravel\Socialite\Two\User)->setRaw(['email_verified' => true])
            ->map(['id' => 'g-456', 'name' => 'Gérald', 'email' => 'gerald.gyss@gmail.com', 'avatar' => null]));
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $back = $this->get('/auth/google/callback')->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/oauth/authorize', $back);
        $this->get($back)->assertOk()->assertSee('gerald.gyss@gmail.com')->assertSee('Autoriser');

        $redirect = $this->post(route('passport.authorizations.approve'), ['state' => 'etat', 'client_id' => $client->getKey(), 'auth_token' => session('authToken')])
            ->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK, $redirect);
        $this->assertGuest('web');
        $this->get('/')->assertRedirect('/login');

        // Le jeton obtenu lit et écrit.
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $params);
        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client->getKey(), 'redirect_uri' => self::CALLBACK,
            'code' => $params['code'], 'code_verifier' => $verifier,
        ])->assertOk()->json('access_token');
        $this->app['auth']->forgetGuards();
        $bearer = ['Authorization' => 'Bearer '.$token];
        $this->assertCount(15, $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $bearer)->assertOk()->json('result.tools'));
        $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'creer_tache', 'arguments' => ['nom' => 'Depuis le Claude personnel']]], $bearer)->assertOk();
        $this->assertSame('Depuis le Claude personnel', Task::query()->sole()->name);

        // Adresse retirée du réglage : accès coupé aussitôt, même avec un jeton valable.
        config(['gap.connector_emails' => '']);
        $this->app['auth']->forgetGuards();
        $this->rpc(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'], $bearer)->assertForbidden();
    }

    public function test_another_account_or_a_token_without_the_scope_is_refused(): void
    {
        Passport::actingAs(User::query()->forceCreate(['name' => 'Autre', 'email' => 'autre@hybride-conseil.fr']), ['mcp:use'], 'api');
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden()->assertJsonPath('error.message', 'Compte non autorisé dans GAP.');

        Passport::actingAs(User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']), [], 'api');
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();
    }

    public function test_reading_tasks_clients_time_and_agenda(): void
    {
        $this->actAsClaude();
        $bonzom = Client::create(['name' => 'Bonzom et Fils']);
        $today = Task::create(['name' => 'Appeler Carole', 'client_id' => $bonzom->id, 'due_on' => '2026-12-16', 'due_time' => '14:00', 'track' => TaskTrack::InProduction]);
        Task::create(['name' => 'Vieille relance', 'client_id' => $bonzom->id, 'due_on' => '2026-12-10']);
        Task::create(['name' => 'Sans date']);
        app(TimeTracker::class)->log($today, null, CarbonImmutable::today(), 90, note: 'Préparation');

        $r = $this->tool('lister_taches', ['vue' => 'aujourdhui']);
        $this->assertSame(1, $r['data']['nombre']);
        $this->assertSame('Appeler Carole', $r['data']['taches'][0]['nom']);
        $this->assertSame('14:00', $r['data']['taches'][0]['heure']);
        $this->assertSame('1 h 30', $r['data']['taches'][0]['temps_passe']);

        $this->assertSame(['Vieille relance'], array_column($this->tool('lister_taches', ['vue' => 'retard'])['data']['taches'], 'nom'));
        $this->assertSame(2, $this->tool('lister_taches', ['client' => 'bonzom'])['data']['nombre']);

        $fiche = $this->tool('fiche_tache', ['tache_id' => $today->id])['data'];
        $this->assertSame('Bonzom et Fils', $fiche['client']);
        $this->assertSame('Préparation', $fiche['saisies_de_temps'][0]['note']);

        $clients = $this->tool('lister_clients', ['avec_taches' => true])['data'];
        $this->assertSame(['Bonzom et Fils'], array_column($clients['clients'], 'nom'));

        $time = $this->tool('temps_passe', ['periode' => 'semaine'])['data'];
        $this->assertSame('1 h 30', $time['total']);
        $this->assertSame('Bonzom et Fils', $time['par_client'][0]['client']);

        $stats = $this->tool('statistiques', ['periode' => 'semaine'])['data'];
        $this->assertSame(['nom' => 'Temps saisi', 'valeur' => '1 h 30'], array_slice($stats['chiffres'][0], 0, 2));
        $this->assertSame('Bonzom et Fils', $this->tool('statistiques', ['rubrique' => 'clients', 'periode' => 'mois'])['data']['details'][1]['lignes'][0]['Client']);
        foreach (array_keys(StatistiquesTool::REPORTS) as $section) {
            $this->assertSame($section, $this->tool('statistiques', ['rubrique' => $section, 'periode' => 'annee'])['data']['rubrique']);
        }
        $this->assertTrue($this->tool('statistiques', ['date' => 'bientôt'])['error']);

        $this->assertTrue($this->tool('agenda')['error'], 'Agenda non connecté : message clair.');
        $this->assertTrue($this->tool('fiche_tache', ['tache_id' => 999])['error']);
        $this->assertSame(0, ActivityLog::count(), 'La lecture ne s\'inscrit pas au journal.');
    }

    public function test_creating_updating_and_finishing_a_task_is_logged_with_the_agent(): void
    {
        $this->actAsClaude();
        $client = Client::create(['name' => 'Mairie de Canet-en-Roussillon']);

        $r = $this->tool('creer_tache', ['nom' => 'Préparer le rapport', 'client' => 'canet', 'echeance' => '18/12/2026', 'heure' => '9h30', 'agent' => 'Point du matin']);
        $this->assertFalse($r['error'], $r['text']);
        $task = Task::query()->sole();
        $this->assertSame($client->id, $task->client_id);
        $this->assertSame(TaskTrack::Inbox, $task->track);
        $this->assertSame('2026-12-18', $task->due_on->toDateString());
        $this->assertSame('09:30', substr((string) $task->due_time, 0, 5));

        $log = ActivityLog::query()->sole();
        $this->assertSame('Point du matin', $log->agent);
        $this->assertSame('task_created', $log->action);
        $this->assertSame($task->id, $log->subject_id);
        $this->assertSame('canet', $log->details['client']);

        $this->assertFalse($this->tool('modifier_tache', ['tache_id' => $task->id, 'suivi' => 'in_production', 'echeance' => ''])['error']);
        $task->refresh();
        $this->assertSame(TaskTrack::InProduction, $task->track);
        $this->assertNull($task->due_on);
        $details = ActivityLog::query()->latest('id')->first()->details;
        $this->assertSame(['inbox', '2026-12-18'], [$details['avant : suivi'], $details['avant : echeance']]);

        $this->tool('modifier_tache', ['tache_id' => $task->id, 'etat' => 'done']);
        $this->assertSame(TaskState::Done, $task->fresh()->state);
        $this->assertNotNull($task->fresh()->closed_at);
        $this->assertSame(3, ActivityLog::count());
        $this->assertStringStartsWith('Tâche terminée', ActivityLog::query()->latest('id')->first()->summary);
    }

    public function test_claude_lists_projects_and_links_tasks_to_them(): void
    {
        $this->actAsClaude();
        $client = Client::create(['name' => 'Camping Al Sol']);
        $other = Client::create(['name' => 'Boulangerie']);
        $project = Project::create(['name' => 'Refonte du site', 'client_id' => $client->id, 'ends_on' => '2027-01-31']);
        Project::create(['name' => 'Ancien', 'client_id' => $client->id, 'status' => 'done']);

        $task = Task::findOrFail($this->tool('creer_tache', ['nom' => 'Maquette', 'projet_id' => $project->id])['data']['tache_id']);
        $this->assertSame([$project->id, $client->id], [$task->project_id, $task->client_id]);
        $this->assertSame('Refonte du site', $this->tool('fiche_tache', ['tache_id' => $task->id])['data']['projet']);

        $list = $this->tool('lister_projets', ['client' => 'camping'])['data'];
        $this->assertSame(1, $list['nombre']);
        $this->assertSame([$project->id, 1, '31/01/2027'], [$list['projets'][0]['projet_id'], $list['projets'][0]['taches'], $list['projets'][0]['fin_prevue']]);
        $this->assertSame(2, $this->tool('lister_projets', ['statut' => 'tous'])['data']['nombre']);
        $this->assertSame(1, $this->tool('lister_taches', ['projet_id' => $project->id])['data']['nombre']);

        // Projet inconnu, ou d'un autre client : expliqué, rien ne change.
        $this->assertStringContainsString('Aucun projet', $this->tool('modifier_tache', ['tache_id' => $task->id, 'projet_id' => 999])['text']);
        $foreign = Task::create(['name' => 'Affiches', 'client_id' => $other->id]);
        $this->assertStringContainsString('Camping Al Sol', $this->tool('modifier_tache', ['tache_id' => $foreign->id, 'projet_id' => $project->id])['text']);
        $this->assertNull($foreign->fresh()->project_id);

        $this->tool('modifier_tache', ['tache_id' => $task->id, 'suivi' => 'to_plan']);
        $this->assertSame($project->id, $task->fresh()->project_id);
        $this->tool('modifier_tache', ['tache_id' => $task->id, 'projet_id' => 0]);
        $this->assertNull($task->fresh()->project_id);
    }

    public function test_claude_lists_objectives_and_links_tasks_to_them(): void
    {
        $this->actAsClaude();
        $client = Client::create(['name' => 'Camping Al Sol']);
        $objective = Objective::create(['name' => 'Migration serveur', 'outcome' => 'Tout est déplacé', 'target_on' => '2027-03-31']);
        $other = Objective::create(['name' => 'Ancien', 'status' => 'achieved']);
        $project = Project::create(['name' => 'Bascule', 'client_id' => $client->id, 'objective_id' => $objective->id]);

        $task = $this->tool('creer_tache', ['nom' => 'Prévenir', 'objectif_id' => $objective->id])['data'];
        $this->assertSame('Migration serveur', $task['objectif']);
        $inProject = $this->tool('creer_tache', ['nom' => 'Copier', 'projet_id' => $project->id])['data'];
        $this->assertSame($objective->id, $inProject['objectif_id'], 'Objectif du projet.');

        $list = $this->tool('lister_objectifs')['data'];
        $this->assertSame(1, $list['nombre']);
        $this->assertSame([2, '31/03/2027', 'Bascule'], [$list['objectifs'][0]['taches'], $list['objectifs'][0]['date_visee'], $list['objectifs'][0]['projets'][0]['nom']]);
        $this->assertSame(2, $this->tool('lister_objectifs', ['statut' => 'tous'])['data']['nombre']);
        $this->assertSame(2, $this->tool('lister_taches', ['objectif_id' => $objective->id])['data']['nombre']);

        $this->assertStringContainsString('Aucun objectif', $this->tool('modifier_tache', ['tache_id' => $task['tache_id'], 'objectif_id' => 999])['text']);
        $this->assertStringContainsString('suit l\'objectif de son projet', $this->tool('modifier_tache', ['tache_id' => $inProject['tache_id'], 'objectif_id' => $other->id])['text']);
        $after = $this->tool('modifier_tache', ['tache_id' => $task['tache_id'], 'objectif_id' => 0])['data'];
        $this->assertArrayNotHasKey('objectif', $after);
        $this->assertNull(Task::find($task['tache_id'])->objective_id);
    }

    public function test_write_errors_are_explained_and_nothing_is_written(): void
    {
        $this->actAsClaude();
        Client::create(['name' => 'Fluidra SA']);
        Client::create(['name' => 'Fluidra Commercial France']);

        $this->assertStringContainsString('Plusieurs clients', $this->tool('creer_tache', ['nom' => 'X', 'client' => 'fluidra'])['text']);
        $this->assertStringContainsString('Échéance illisible', $this->tool('creer_tache', ['nom' => 'X', 'echeance' => 'bientôt'])['text']);
        $this->assertStringContainsString('Google Agenda n\'est pas connecté', $this->tool('creer_tache', ['nom' => 'X', 'creneau' => true])['text']);
        $this->assertStringContainsString('Suivi inconnu', $this->tool('creer_tache', ['nom' => 'X', 'suivi' => 'demain'])['text']);
        $this->assertTrue($this->tool('creer_tache', ['nom' => '  '])['error']);
        $this->assertTrue($this->tool('modifier_tache', ['tache_id' => 1])['error']);

        $this->assertSame(0, Task::count());
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_logging_time_on_a_task_or_a_client(): void
    {
        $this->actAsClaude();
        $hc = Client::query()->where('name', 'HC')->sole(); // client interne créé par la migration
        $task = Task::create(['name' => 'Refonte', 'client_id' => Client::create(['name' => 'USAP'])->id]);

        $r = $this->tool('saisir_temps', ['tache_id' => $task->id, 'duree' => '1h30', 'note' => 'Maquettes']);
        $this->assertFalse($r['error'], $r['text']);
        $this->assertTrue($r['data']['facturable']);
        $this->assertSame('1 h 30', $r['data']['temps_total_de_la_tache']);

        $r = $this->tool('saisir_temps', ['client' => 'HC', 'duree' => '45', 'date' => '2026-12-15', 'heure_debut' => '08:00']);
        $this->assertFalse($r['error'], $r['text']);
        $internal = TimeEntry::query()->where('client_id', $hc->id)->sole();
        $this->assertFalse($internal->billable);
        $this->assertSame('2026-12-15 08:00', $internal->started_at->format('Y-m-d H:i'));

        $this->assertTrue($this->tool('saisir_temps', ['tache_id' => $task->id, 'duree' => 'longtemps'])['error']);
        $this->assertTrue($this->tool('saisir_temps', ['tache_id' => $task->id, 'duree' => '30', 'date' => now()->addDay()->toDateString()])['error'], 'Jamais dans le futur.');
        $this->assertSame(2, TimeEntry::count());
        $this->assertSame(['time_logged', 'time_logged'], ActivityLog::query()->pluck('action')->all());
    }

    public function test_agent_reports_are_filed_listed_and_read(): void
    {
        $user = $this->actAsClaude();
        $client = Client::create(['name' => 'Boitaclous']);

        $r = $this->tool('deposer_compte_rendu', ['agent' => 'Veille SEO', 'titre' => 'Bilan de la semaine', 'contenu' => "## Points\n- Trafic en hausse\n<script>alert(1)</script>", 'client' => 'boitaclous']);
        $this->assertFalse($r['error'], $r['text']);
        $report = AgentReport::query()->sole();
        $this->assertSame($client->id, $report->client_id);
        $this->assertSame('Veille SEO', ActivityLog::query()->sole()->agent);

        $this->actingAs($user, 'web');
        $this->get('/agents/comptes-rendus')->assertOk()->assertSee('Bilan de la semaine')->assertSee('Veille SEO');
        $this->get('/agents/journal')->assertOk()->assertSee('Compte rendu : Bilan de la semaine');

        Livewire::test(ManageAgentReports::class)->mountTableAction('view', $report)
            ->assertMountedActionModalSee('Trafic en hausse')->assertMountedActionModalDontSeeHtml('<script>');
        $this->assertNotNull($report->fresh()->read_at);
    }

    public function test_cutting_claude_revokes_every_token(): void
    {
        $user = User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', [self::CALLBACK], confidential: false);
        $token = $user->tokens()->forceCreate(['id' => Str::random(40), 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);

        $this->actingAs($user);
        $this->assertSame('Claude', Connections::claudeConnections()[0]['name']);

        // Une seconde connexion, par l'autre adresse de Gérald : chacune se coupe à part.
        $other = User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald.gyss@gmail.com']);
        $kept = $other->tokens()->forceCreate(['id' => Str::random(40), 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);
        $this->assertCount(2, Connections::claudeConnections());

        Livewire::test(Connections::class)->callAction('claudeRevoke', ['connections' => []])->assertHasActionErrors(['connections']);
        Livewire::test(Connections::class)->callAction('claudeRevoke', ['connections' => [$client->getKey().'|'.$user->getKey()]])->assertHasNoActionErrors();

        $this->assertTrue((bool) $token->fresh()->revoked);
        $this->assertFalse((bool) $kept->fresh()->revoked);
        $this->assertSame(['gerald.gyss@gmail.com'], array_column(Connections::claudeConnections(), 'account'));
        $this->assertInstanceOf(OAuthClient::class, $client);
    }

    public function test_claude_lists_and_files_requests_for_gap(): void
    {
        $this->actAsClaude();
        FeatureRequest::create(['title' => 'Vue mensuelle du temps', 'section' => 'time']);
        FeatureRequest::create(['title' => 'Ancienne idée', 'section' => 'general', 'status' => RequestStatus::Rejected, 'rejection_reason' => 'Non.']);

        $open = $this->tool('lister_demandes')['data'];
        $this->assertSame(1, $open['nombre']);
        $this->assertSame('Temps', $open['demandes'][0]['rubrique']);
        $this->assertSame(2, $this->tool('lister_demandes', ['statut' => 'toutes'])['data']['nombre']);
        $this->assertSame(1, $this->tool('lister_demandes', ['statut' => 'toutes', 'texte' => 'mensuelle'])['data']['nombre']);

        $created = $this->tool('creer_demande', ['titre' => 'Exporter les saisies', 'rubrique' => 'time', 'priorite' => 'haute', 'agent' => 'Revue du soir']);
        $this->assertFalse($created['error'], $created['text']);
        $request = FeatureRequest::query()->latest('id')->first();
        $this->assertSame(['Exporter les saisies', 'time', 1, 'claude', 'Revue du soir'], [$request->title, $request->section, $request->priority, $request->source, $request->author]);
        $this->assertSame('Demande déposée', ActivityLog::query()->latest('id')->first()->actionLabel());

        $this->assertTrue($this->tool('creer_demande', ['titre' => 'X', 'rubrique' => 'inconnue'])['error']);
        $this->assertTrue($this->tool('creer_demande', ['titre' => ''])['error']);
    }
}
