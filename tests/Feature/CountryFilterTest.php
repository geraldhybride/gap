<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictToFrance;
use App\Models\AppSetting;
use App\Services\Security\GeoIp;
use App\Services\Security\TemporaryAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeGeoIp;
use Tests\TestCase;

class CountryFilterTest extends TestCase
{
    use RefreshDatabase;

    private const FRANCE = '90.1.2.3';

    private const ABROAD = '8.8.8.8';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gap.country_filter.enabled' => true]);
        $this->app->instance(GeoIp::class, new FakeGeoIp([self::FRANCE => 'FR', self::ABROAD => 'US']));
    }

    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_france_passes(): void
    {
        $this->fromIp(self::FRANCE)->get('/login')->assertOk();
    }

    public function test_abroad_is_refused_with_its_country(): void
    {
        $this->fromIp(self::ABROAD)->get('/login')->assertForbidden()
            ->assertSee('accessible que depuis la France')
            ->assertSee('États-Unis');
    }

    public function test_an_unknown_address_is_refused(): void
    {
        $this->fromIp('203.0.113.9')->get('/login')->assertForbidden();
    }

    public function test_open_paths_stay_reachable_from_abroad(): void
    {
        $this->fromIp(self::ABROAD)->get('/up')->assertOk();
        // Connecteur Claude (serveurs d'Anthropic aux États-Unis) : jamais 403 du blocage, le jeton OAuth décide.
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
        $this->fromIp(self::ABROAD)->postJson('/mcp', [])->assertUnauthorized();
        $this->fromIp(self::ABROAD)->getJson('/.well-known/oauth-authorization-server')->assertOk();
    }

    public function test_private_addresses_pass(): void
    {
        $this->fromIp('127.0.0.1')->get('/login')->assertOk();
        $this->fromIp('192.168.1.20')->get('/login')->assertOk();
    }

    public function test_nothing_is_blocked_without_the_country_base(): void
    {
        $this->app->instance(GeoIp::class, new FakeGeoIp([], present: false));

        $this->fromIp(self::ABROAD)->get('/login')->assertOk();
    }

    public function test_the_ssh_switch_turns_the_filter_off_and_on(): void
    {
        $this->artisan('gap:filtre', ['action' => 'off'])->assertSuccessful();
        $this->assertFalse(RestrictToFrance::enabled());
        $this->fromIp(self::ABROAD)->get('/login')->assertOk();

        $this->artisan('gap:filtre', ['action' => 'on'])->assertSuccessful();
        $this->fromIp(self::ABROAD)->get('/login')->assertForbidden();
    }

    public function test_the_rescue_link_opens_this_address_for_ten_minutes(): void
    {
        $link = TemporaryAccess::newLink();
        $path = parse_url($link, PHP_URL_PATH);

        $this->fromIp(self::ABROAD)->get($path)->assertOk()->assertSee('Accès ouvert pour 10 minutes');
        $this->fromIp(self::ABROAD)->get('/login')->assertOk();
        $this->fromIp('1.1.1.1')->get('/login')->assertForbidden(); // une autre adresse reste refusée
        $this->assertSame(self::ABROAD, TemporaryAccess::uses()[0]['ip']);

        $this->travel(11)->minutes();
        $this->fromIp(self::ABROAD)->get('/login')->assertForbidden();
    }

    public function test_a_wrong_or_replaced_rescue_link_does_nothing(): void
    {
        $old = parse_url(TemporaryAccess::newLink(), PHP_URL_PATH);
        TemporaryAccess::newLink();

        $this->fromIp(self::ABROAD)->get($old)->assertNotFound();
        $this->fromIp(self::ABROAD)->get('/acces-secours/inconnu')->assertNotFound();
        $this->fromIp(self::ABROAD)->get('/login')->assertForbidden();
        $this->assertNotSame('', (string) json_encode(AppSetting::get('security.bypass')));
    }
}
