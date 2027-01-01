<?php

namespace Tests\Feature;

use App\Filament\Resources\AgentReports\Pages\ManageAgentReports;
use App\Http\Middleware\SecurityHeaders;
use App\Models\AgentReport;
use App\Models\User;
use App\Support\SafeMarkdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.21.1 : en-têtes, comptes rendus des agents, connexions OAuth. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_has_security_headers_and_https_is_kept(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', SecurityHeaders::POLICY);
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_an_agent_report_keeps_its_layout_but_no_image_html_or_style(): void
    {
        $body = "## Bilan\n\n- **Un** [lien](https://exemple.fr/page) et [piège](javascript:alert(1))\n\n| A | B |\n|---|:-:|\n| 1 | 2 |\n\n"
            ."![x](https://pirate.example/x?d=secret)\n\n<div style=\"position:fixed;inset:0\">Reconnectez-vous</div>\n\n<img src=\"https://pirate.example/y\">";
        $html = (string) SafeMarkdown::html($body);
        $this->assertStringContainsString('<h2>Bilan</h2>', $html);
        $this->assertStringContainsString('<strong>Un</strong>', $html);
        $this->assertStringContainsString('href="https://exemple.fr/page"', $html);
        $this->assertStringContainsString('<table>', $html);
        foreach (['pirate.example', '<img', 'style=', '<div', 'javascript:'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }

        $this->actingAs(User::factory()->create());
        $report = AgentReport::create(['agent' => 'Veille', 'title' => 'Point', 'body' => $body]);
        Livewire::test(ManageAgentReports::class)->mountTableAction('view', $report)
            ->assertMountedActionModalSeeHtml('<h2>Bilan</h2>')->assertMountedActionModalDontSeeHtml('pirate.example');
    }

    public function test_registrations_are_limited_per_day_for_one_address(): void
    {
        $payload = ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']];
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/oauth/register', $payload)->assertCreated();
        }
        $this->postJson('/oauth/register', $payload)->assertStatus(429);
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
        $this->postJson('/oauth/device/code')->assertNotFound(); // voie « par appareil » de Passport, inutilisée
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/oauth/register', $payload)->assertCreated();
    }

    public function test_only_connections_never_authorized_are_purged(): void
    {
        $user = User::factory()->create();
        $make = function (int $days, bool $used) use ($user): string {
            $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/cb'], false);
            $client->forceFill(['created_at' => now()->subDays($days)])->save();
            if ($used) {
                DB::table('oauth_access_tokens')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'client_id' => $client->id, 'scopes' => '[]',
                    'revoked' => true, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->subDays($days)]);
            }

            return (string) $client->id;
        };
        $never = $make(3, false);
        $kept = [$make(0, false), $make(3, true), $make(60, true), $make(60, false), config('gap.extension.client_id')];

        $this->artisan('connexions:purger')->assertSuccessful();

        $this->assertNull(Client::query()->find($never));
        $this->assertSame(5, Client::query()->whereKey($kept)->count());
        $this->assertSame(1, DB::table('oauth_access_tokens')->count(), 'Jeton expiré depuis 60 jours effacé, celui de 3 jours gardé.');
    }
}
