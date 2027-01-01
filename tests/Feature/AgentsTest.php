<?php

namespace Tests\Feature;

use App\Filament\Resources\Agents\Pages\ManageAgents;
use App\Models\Agent;
use App\Models\AgentReport;
use App\Models\AgentRun;
use App\Models\User;
use App\Services\Agents\RoutineTrigger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

/** Étape 6 (0.6.0) : registre des agents, lancement par le déclencheur API, programmation, comptes rendus rattachés. */
class AgentsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'sk-ant-oat01-abcdefghijklmnopqrstuvwxyz0123456789';

    private const FIRE = 'https://api.anthropic.com/v1/claude_code/routines/trig_01AbCdEf/fire';

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
        // Vendredi 18/12/2026 à 10 h, heure de Paris.
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'Europe/Paris'));
    }

    private function agent(array $attributes = []): Agent
    {
        return Agent::query()->create($attributes + ['name' => 'Veille SEO', 'trigger_id' => 'trig_01AbCdEf', 'token' => self::TOKEN]);
    }

    private function fakeAnthropic(int $status = 200): void
    {
        Http::fake(['api.anthropic.com/*' => $status === 200
            ? Http::response(['type' => 'routine_fire', 'claude_code_session_id' => 'session_123', 'claude_code_session_url' => 'https://claude.ai/code/session_123'])
            : Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'Invalid token']], $status)]);
    }

    public function test_trigger_address_token_and_schedule_are_understood(): void
    {
        $this->assertSame('trig_01AbCdEf', RoutineTrigger::parseTriggerId(self::FIRE));
        $this->assertSame('trig_01AbCdEf', RoutineTrigger::parseTriggerId('trig_01AbCdEf'));
        $this->assertNull(RoutineTrigger::parseTriggerId('https://pirate.example/v1/claude_code/routines/trig_01/fire'));
        $this->assertTrue(RoutineTrigger::validToken(self::TOKEN));
        $this->assertFalse(RoutineTrigger::validToken('sk-ant-api03-xxxxxxxxxxxxxxxx'));

        $agent = $this->agent(['schedule_days' => ['5', 1, 3], 'schedule_time' => '08:00']);
        $this->assertSame([1, 3, 5], $agent->schedule_days);
        $this->assertSame('Lundi, mercredi, vendredi à 08:00', $agent->scheduleLabel());
        // Vendredi 10 h : le créneau de 8 h est passé, prochain = lundi 21/12 à 8 h.
        $this->assertSame('21/12/2026 08:00', $agent->next_run_at->format('d/m/Y H:i'));

        $agent->update(['schedule_days' => [1, 2, 3, 4, 5], 'schedule_time' => '18:30']);
        $this->assertSame('Du lundi au vendredi à 18:30', $agent->scheduleLabel());
        $this->assertSame('18/12/2026 18:30', $agent->fresh()->next_run_at->format('d/m/Y H:i'));

        $agent->update(['enabled' => false]);
        $this->assertNull($agent->fresh()->next_run_at);

        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('agents')->value('token'), 'Jeton chiffré en base.');
    }

    public function test_a_launch_calls_the_api_trigger_and_keeps_the_session(): void
    {
        $this->fakeAnthropic();
        $agent = $this->agent(['default_text' => 'Analyse la semaine.']);

        $run = app(RoutineTrigger::class)->fire($agent, 'Insiste sur Canet.');

        $this->assertSame('launched', $run->status);
        $this->assertSame('https://claude.ai/code/session_123', $run->session_url);
        $this->assertSame('Insiste sur Canet.', $run->text);
        $this->assertNotNull($agent->fresh()->last_run_at);
        Http::assertSent(function (HttpRequest $request) use ($run) {
            return $request->url() === self::FIRE
                && $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
                && $request->hasHeader('anthropic-version', RoutineTrigger::API_VERSION)
                && str_contains($request['text'], 'Analyse la semaine.')
                && str_contains($request['text'], 'Insiste sur Canet.')
                && str_contains($request['text'], 'lancement_id = '.$run->id);
        });
    }

    public function test_refusals_are_explained_and_the_hourly_limit_is_kept(): void
    {
        $this->fakeAnthropic(401);
        $agent = $this->agent();

        $run = app(RoutineTrigger::class)->fire($agent);
        $this->assertSame('failed', $run->status);
        $this->assertSame(401, $run->http_status);
        $this->assertStringContainsString('Jeton refusé', $run->error);
        $this->assertStringNotContainsString(self::TOKEN, $run->error);

        for ($i = 0; $i < RoutineTrigger::HOURLY_LIMIT; $i++) {
            $agent->runs()->create(['trigger' => 'manual', 'status' => 'launched']);
        }
        Http::fake();
        $run = app(RoutineTrigger::class)->fire($agent);
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('30 lancements par heure', $run->error);
        Http::assertNothingSent();
    }

    public function test_scheduled_agents_are_launched_once_and_missed_runs_are_not_caught_up(): void
    {
        $this->fakeAnthropic();
        $agent = $this->agent(['schedule_days' => [5], 'schedule_time' => '10:30']);
        $late = $this->agent(['name' => 'Point du lundi', 'schedule_days' => [5], 'schedule_time' => '10:30']);
        $late->forceFill(['next_run_at' => CarbonImmutable::parse('2026-12-18 09:00', 'Europe/Paris')])->saveQuietly();

        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:31', 'Europe/Paris'));
        $this->artisan('agents:lancer')->assertSuccessful();
        $this->artisan('agents:lancer')->assertSuccessful();

        $this->assertSame(1, $agent->runs()->count(), 'Un seul lancement pour la même heure.');
        $this->assertSame('schedule', $agent->runs()->sole()->trigger);
        $this->assertSame('25/12/2026 10:30', $agent->fresh()->next_run_at->format('d/m/Y H:i'));
        $this->assertSame('skipped', $late->runs()->sole()->status);
        Http::assertSentCount(1);
    }

    public function test_the_report_of_a_launch_is_linked_to_its_agent_and_run(): void
    {
        $this->fakeAnthropic();
        $agent = $this->agent();
        $run = app(RoutineTrigger::class)->fire($agent);
        $other = app(RoutineTrigger::class)->fire($agent);
        Passport::actingAs(User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald@hybride-conseil.fr']), ['mcp:use'], 'api');

        $call = fn (array $arguments) => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'deposer_compte_rendu', 'arguments' => $arguments]],
            ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-11-25'])->assertOk()->json('result');

        $result = $call(['agent' => 'Veille SEO', 'titre' => 'Bilan', 'contenu' => 'Rien à signaler.', 'lancement_id' => $run->id]);
        $this->assertFalse($result['isError'] ?? false, $result['content'][0]['text']);
        $report = AgentReport::query()->sole();
        $this->assertSame([$agent->id, $run->id], [$report->agent_id, $report->agent_run_id]);

        // Sans numéro : l'agent de même nom et son dernier lancement sans compte rendu.
        $call(['agent' => 'veille seo', 'titre' => 'Bilan 2', 'contenu' => 'Toujours rien.']);
        $this->assertSame($other->id, AgentReport::query()->latest('id')->first()->agent_run_id);

        $this->assertTrue($call(['agent' => 'X', 'titre' => 'T', 'contenu' => 'C', 'lancement_id' => 999])['isError']);
    }

    /** 0.20.3 : sans cette phrase dans sa consigne, l'agent peut ignorer le texte envoyé par GAP (bloc non fiable). */
    public function test_the_registry_gives_the_sentence_to_paste_in_the_prompt(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertStringContainsString('routine-fire-payload', RoutineTrigger::PROMPT_HINT);
        $this->assertStringContainsString('lancement_id', RoutineTrigger::PROMPT_HINT);

        $agent = $this->agent();
        Livewire::test(ManageAgents::class)
            ->mountTableAction('edit', $agent)
            ->assertMountedActionModalSee('À coller dans la consigne de la tâche')
            ->assertMountedActionModalSee('Le bloc routine-fire-payload contient le texte de ce lancement');
    }

    public function test_the_registry_creates_keeps_the_token_and_launches(): void
    {
        $this->signIn();
        $this->fakeAnthropic();

        Livewire::test(ManageAgents::class)
            ->callAction('create', ['name' => 'Veille SEO', 'trigger_id' => self::FIRE, 'token' => self::TOKEN,
                'schedule_days' => ['1'], 'schedule_time' => '08:00', 'enabled' => true])
            ->assertHasNoActionErrors();
        $agent = Agent::query()->sole();
        $this->assertSame('trig_01AbCdEf', $agent->trigger_id);
        $this->assertSame(self::TOKEN, $agent->token);

        Livewire::test(ManageAgents::class)
            ->callTableAction('edit', $agent, ['name' => 'Veille SEO hebdo', 'token' => ''])
            ->assertHasNoTableActionErrors();
        $this->assertSame(self::TOKEN, $agent->fresh()->token, 'Champ vide = jeton gardé.');

        Livewire::test(ManageAgents::class)
            ->callAction('create', ['name' => 'Mauvais', 'trigger_id' => 'https://pirate.example/fire', 'token' => 'abc'])
            ->assertHasActionErrors(['trigger_id', 'token']);

        Livewire::test(ManageAgents::class)->callTableAction('launch', $agent, ['text' => 'Maintenant'])
            ->assertNotified('Agent lancé');
        $this->assertSame('launched', AgentRun::query()->sole()->status);

        $this->get('/agents/registre')->assertOk()->assertSee('Veille SEO hebdo')->assertSee('Lundi à 08:00')->assertDontSee(self::TOKEN);
        $this->get('/agents/lancements')->assertOk()->assertSee('Veille SEO hebdo')->assertSee('Lancé');
    }
}
