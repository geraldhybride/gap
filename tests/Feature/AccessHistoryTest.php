<?php

namespace Tests\Feature;

use App\Filament\Pages\Security;
use App\Filament\Resources\AccessEvents\Pages\ListAccessEvents;
use App\Models\AccessEvent;
use App\Services\Security\GeoIp;
use App\Services\Security\TemporaryAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
