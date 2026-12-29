<?php

namespace Tests\Feature;

use App\Filament\Pages\Security;
use App\Filament\Resources\AccessEvents\Pages\ListAccessEvents;
use App\Models\AccessDetail;
use App\Models\AccessEvent;
use App\Services\Security\AccessHistory;
use App\Services\Security\GeoIp;
use App\Services\Security\TemporaryAccess;
use App\Support\UserAgent;
use App\Support\WorldMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Mockery;
use Tests\Support\FakeGeoIp;
use Tests\TestCase;

/** Historique des accès (0.10.0). */
class AccessHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const FRANCE = '90.1.2.3';

    private const ABROAD = '8.8.8.8';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(GeoIp::class, new FakeGeoIp([self::FRANCE => 'FR', self::ABROAD => 'US']));
    }

    /** Google rend ces adresses, une par connexion, dans l'ordre. */
    private function googleReturns(string ...$emails): void
    {
        $users = array_map(fn (string $email) => (new SocialiteUser)->setRaw(['email_verified' => true])->map([
            'id' => 'g-'.md5($email), 'name' => 'Gérald', 'email' => $email, 'avatar' => null,
        ]), $emails);
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn(...$users);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_logins_refusals_and_logouts_are_recorded(): void
    {
        $this->googleReturns('intrus@exemple.fr', 'gerald@hybride-conseil.fr');
        $this->withServerVariables(['REMOTE_ADDR' => self::FRANCE])->get('/auth/google/callback');
        $refused = AccessEvent::query()->sole();
        $this->assertSame('login_refused', $refused->type);
        $this->assertSame('intrus@exemple.fr', $refused->email);
        $this->assertSame('FR', $refused->country);

        $this->withServerVariables(['REMOTE_ADDR' => self::FRANCE])->get('/auth/google/callback');
        $this->assertSame('gerald@hybride-conseil.fr', AccessEvent::query()->where('type', 'login')->sole()->email);

        auth()->logout();
        $this->assertSame(1, AccessEvent::query()->where('type', 'logout')->count());
    }

    public function test_refusals_from_abroad_are_grouped_by_address_and_hour(): void
    {
        config(['gap.country_filter.enabled' => true]);

        foreach (range(1, 3) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => self::ABROAD])->get('/login')->assertForbidden();
        }
        $event = AccessEvent::query()->sole();
        $this->assertSame('country_refused', $event->type);
        $this->assertSame('US', $event->country);
        $this->assertSame(3, $event->hits);
        $this->assertSame('/login', $event->path);

        $this->travel(2)->hours();
        $this->withServerVariables(['REMOTE_ADDR' => self::ABROAD])->get('/login')->assertForbidden();
        $this->assertSame(2, AccessEvent::query()->count());
    }

    public function test_the_rescue_link_is_recorded_when_created_and_used(): void
    {
        $this->signIn();
        Livewire::test(Security::class)->callAction('newLink');
        $this->assertSame(1, AccessEvent::query()->where('type', 'bypass_created')->count());

        config(['gap.country_filter.enabled' => true]);
        $path = parse_url(TemporaryAccess::newLink(), PHP_URL_PATH);
        $this->withServerVariables(['REMOTE_ADDR' => self::ABROAD])->get($path)->assertOk();
        $used = AccessEvent::query()->where('type', 'bypass_used')->sole();
        $this->assertSame(self::ABROAD, $used->ip);
        $this->assertSame('US', $used->country);
    }

    public function test_the_history_screen_and_the_security_summary(): void
    {
        $this->signIn();
        AccessEvent::query()->create(['type' => 'login', 'ip' => self::FRANCE, 'country' => 'FR', 'email' => 'gerald@hybride-conseil.fr', 'created_at' => now()]);
        AccessEvent::query()->create(['type' => 'country_refused', 'ip' => self::ABROAD, 'country' => 'US', 'hits' => 5, 'created_at' => now()]);
        $old = AccessEvent::query()->create(['type' => 'login', 'ip' => '1.1.1.1', 'created_at' => now()->subMonths(13)]);

        $this->get('/historique-acces')->assertOk()->assertSee('Historique des accès')
            ->assertSee('5 tentatives hors de France (1 adresse)', false);
        Livewire::test(ListAccessEvents::class)
            ->assertCanSeeTableRecords(AccessEvent::query()->whereKeyNot($old->id)->get())
            ->set('activeTab', 'refus')
            ->assertCanSeeTableRecords(AccessEvent::query()->where('type', 'country_refused')->get())
            ->assertCanNotSeeTableRecords(AccessEvent::query()->where('type', 'login')->get());

        $this->get('/securite')->assertOk()->assertSee('Activité des 7 derniers jours')
            ->assertSee('Accès refusé hors de France')->assertSee('(5 tentatives)', false)->assertSee('États-Unis');

        $this->artisan('model:prune', ['--model' => [AccessEvent::class]]);
        $this->assertModelMissing($old);
        $this->assertSame(2, AccessEvent::query()->count());
    }

    public function test_the_world_map_counts_attempts_by_country_and_follows_tabs_and_filters(): void
    {
        $this->signIn();
        $this->assertStringContainsString('id="land"', file_get_contents(public_path(WorldMap::IMAGE)));
        AccessEvent::query()->delete();
        $this->get('/historique-acces')->assertOk()->assertDontSee('Origine des tentatives');

        $event = fn (string $type, ?string $ip, ?string $country, int $hits = 1, int $days = 0) => AccessEvent::query()->create(
            ['type' => $type, 'ip' => $ip, 'country' => $country, 'hits' => $hits, 'created_at' => now()->subDays($days)]);
        $event('login', self::FRANCE, 'FR');
        $event('login', self::FRANCE, 'FR');
        $event('login_refused', '90.1.2.4', 'FR');
        $event('logout', self::FRANCE, 'FR');
        $event('bypass_created', self::FRANCE, 'FR');
        $event('country_refused', self::ABROAD, 'US', 8);
        $event('country_refused', self::ABROAD, 'US', 4, 10);
        $event('login', '10.0.0.1', null);

        $page = Livewire::test(ListAccessEvents::class)->assertSee('Origine des tentatives de connexion')->assertSee('États-Unis');
        $origins = $page->instance()->origins();
        $this->assertSame(16, $origins['attempts']);
        $this->assertSame(['US', 'FR', ''], array_column($origins['countries'], 'code'));
        $this->assertSame([12, 3, 1], array_column($origins['countries'], 'attempts'), 'Ni déconnexion ni création du lien de secours.');
        $this->assertSame([12, 1, 0], array_column($origins['countries'], 'refused'));
        $this->assertSame([1, 2, 1], array_column($origins['countries'], 'addresses'));
        $this->assertSame([28.0, 14.0], array_slice(array_column($origins['countries'], 'radius'), 0, 2), 'Quatre fois moins : rayon moitié moindre.');
        $this->assertNull($origins['countries'][2]['point'], 'Pays inconnu : compté, pas placé.');

        // Par date par défaut, tous pays confondus (0.20.1).
        $dates = $page->instance()->getTableRecords()->map(fn (AccessEvent $e) => $e->created_at->getTimestamp())->all();
        $this->assertSame(collect($dates)->sortDesc()->values()->all(), array_values($dates));
        $this->assertNull($page->instance()->getTableGrouping());

        // En option, rangé par pays, dans l'ordre de la carte, le plus récent d'abord dans chaque pays (0.18.1).
        $page->set('tableGrouping', 'country');
        $this->assertSame('country', $page->instance()->getTableGrouping()?->getId());
        $rows = $page->instance()->getTableRecords();
        $this->assertSame(['US', 'US', 'FR', 'FR', 'FR', 'FR', 'FR', null], $rows->pluck('country')->all());
        $this->assertSame([8, 4], $rows->take(2)->pluck('hits')->all());

        $page->filterTable('recent');
        $this->assertSame(8, $page->instance()->origins()['countries'][0]['attempts']);
        $page->resetTableFilters()->set('activeTab', 'connexions');
        $this->assertSame(['FR', ''], array_column($page->instance()->origins()['countries'], 'code'));

        $this->get('/historique-acces')->assertOk()->assertSee('/images/gap/world-1.svg#land', false);
    }

    public function test_every_attempt_keeps_its_detail_without_secrets(): void
    {
        config(['gap.country_filter.enabled' => true]);
        $headers = ['User-Agent' => 'curl/8.1', 'Accept-Language' => 'en-US', 'Referer' => 'https://exemple.com/page?jeton=secret1',
            'X-Forwarded-For' => '10.9.8.7', 'Authorization' => 'Bearer secret2', 'Cookie' => 'a=secret3'];
        $visitor = fn () => $this->withServerVariables(['REMOTE_ADDR' => self::ABROAD, 'REMOTE_PORT' => '51234'])->withHeaders($headers);
        $visitor()->get('/wp-login.php?page=2&token=secret4')->assertForbidden();
        $visitor()->post('/login', ['log' => 'admin', 'pwd' => 'secret5'])->assertForbidden();

        $this->assertSame(2, AccessEvent::query()->sole()->hits, 'Toujours une ligne par heure dans le tableau.');
        [$first, $second] = AccessDetail::query()->orderBy('id')->get()->all();
        $this->assertSame(['/wp-login.php', 'page=2&token=•••', 'GET', 'curl/8.1', 'en-US', 'https://exemple.com/page', 'US'],
            [$first->path, $first->query, $first->method, $first->user_agent, $first->language, $first->referer, $first->country]);
        $this->assertSame('10.9.8.7', $first->technical['headers']['x-forwarded-for']);
        $this->assertSame('51234', $first->technical['port']);
        $this->assertSame(['/login', 'POST', ['log', 'pwd']], [$second->path, $second->method, $second->technical['fields']]);
        $this->assertStringNotContainsString('secret', json_encode(DB::table('access_details')->get()), 'Aucun secret gardé.');

        // Robot insistant : au-delà de la limite du jour, compté sans détail.
        AccessDetail::query()->insert(array_fill(0, AccessDetail::DAILY_LIMIT - 2, ['type' => 'country_refused', 'ip' => self::ABROAD, 'created_at' => now()]));
        $visitor()->get('/')->assertForbidden();
        $this->assertSame(3, AccessEvent::query()->sole()->hits);
        $this->assertSame(AccessDetail::DAILY_LIMIT, AccessDetail::query()->count());
    }

    public function test_the_rescue_link_token_is_never_kept(): void
    {
        $path = parse_url(TemporaryAccess::newLink(), PHP_URL_PATH);
        $this->withServerVariables(['REMOTE_ADDR' => self::ABROAD])->withHeaders(['Referer' => 'https://g.hybride.app'.$path])->get($path)->assertOk();
        $detail = AccessDetail::query()->sole();
        $this->assertSame('/acces-secours', $detail->path);
        $this->assertStringNotContainsString(basename($path), json_encode($detail->getAttributes()));
    }

    public function test_the_detail_of_an_address_lists_new_and_old_attempts(): void
    {
        $this->signIn();
        $old = AccessEvent::query()->create(['type' => 'country_refused', 'ip' => self::ABROAD, 'country' => 'US', 'hits' => 7, 'path' => '/ancien', 'created_at' => now()->subDays(3)]);
        $request = Request::create('/wp-admin?x=<script>alert(1)</script>', 'GET', server: ['REMOTE_ADDR' => self::ABROAD, 'HTTP_USER_AGENT' => 'Mozilla/5.0 zgrab/0.x']);
        AccessEvent::countryRefused($request, 'US');
        AccessEvent::countryRefused($request, 'US');
        AccessDetail::query()->update(['hostname' => 'dns.google']);

        $history = app(AccessHistory::class)->for(self::ABROAD);
        $this->assertSame([9, 9, 7, 3, 'dns.google'], [$history['attempts'], $history['refused'], $history['undetailed'], $history['rows']->count(), $history['hostname']]);

        Livewire::test(ListAccessEvents::class)->mountTableAction('history', $old)
            ->assertMountedActionModalSee('Adresse '.self::ABROAD)->assertMountedActionModalSee('/ancien')->assertMountedActionModalSee('7 tentatives dans l')->assertMountedActionModalSee('/wp-admin')
            ->assertMountedActionModalSee('Outil de recherche de failles')->assertMountedActionModalSee('dns.google')->assertMountedActionModalSeeHtml('&lt;script&gt;alert(1)')->assertMountedActionModalDontSeeHtml('<script>alert(1)');
    }

    public function test_details_are_kept_twelve_months(): void
    {
        AccessDetail::query()->create(['type' => 'login', 'ip' => '1.1.1.1', 'created_at' => now()->subMonths(13)]);
        $kept = AccessDetail::query()->create(['type' => 'login', 'ip' => '1.1.1.1', 'created_at' => now()->subMonths(11)]);
        $this->artisan('model:prune', ['--model' => [AccessDetail::class]]);
        $this->assertSame([$kept->id], AccessDetail::query()->pluck('id')->all());
    }

    public function test_hostnames_are_looked_up_once_and_never_for_private_addresses(): void
    {
        AccessDetail::query()->create(['type' => 'login', 'ip' => '10.0.0.1', 'created_at' => now()]);
        $this->artisan('acces:noms')->expectsOutputToContain('1 adresse')->assertSuccessful();
        $this->assertSame('', AccessDetail::query()->sole()->hostname);
        $this->artisan('acces:noms')->expectsOutputToContain('0 adresse');
    }

    public function test_user_agents_are_read(): void
    {
        $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36';
        $this->assertSame(['browser' => 'Chrome 150', 'system' => 'macOS', 'device' => 'Ordinateur', 'bot' => null], UserAgent::parse($mac));
        $this->assertSame('Safari 18', UserAgent::parse('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1')['browser']);
        $this->assertSame('Palo Alto Networks (relevé de sécurité)', UserAgent::label('Hello from Palo Alto Networks, find out more'));
        $this->assertSame('Robot', UserAgent::label('NX-preflight/2.0'));
        $this->assertSame('Aucun navigateur indiqué', UserAgent::label(null));
    }
}
