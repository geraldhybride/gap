<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private function googleReturns(string $email, bool $verified = true, string $id = 'g-123'): void
    {
        $google = (new SocialiteUser)->setRaw(['email_verified' => $verified])->map([
            'id' => $id, 'name' => 'Gérald Gyss', 'email' => $email, 'avatar' => 'https://exemple.test/a.png',
        ]);

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_guest_is_sent_to_the_login_page_with_only_google(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->get('/login')->assertOk()
            ->assertSee('Se connecter avec Google')
            ->assertDontSee('type="password"', false);
    }

    public function test_the_allowed_account_signs_in_and_is_created(): void
    {
        $this->googleReturns('Gerald@Hybride-Conseil.fr');

        $this->get('/auth/google/callback')->assertRedirect('/');

        $user = User::query()->sole();
        $this->assertSame('gerald@hybride-conseil.fr', $user->email);
        $this->assertSame('g-123', $user->google_id);
        $this->assertNotNull($user->last_login_at);
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk()->assertSee('À faire aujourd\'hui');
    }

    public function test_any_other_address_is_refused(): void
    {
        $this->googleReturns('virginie@hybride-conseil.fr');

        $this->get('/auth/google/callback')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        $this->get('/login')->assertSee('n&#039;est pas autorisée', false);
    }

    public function test_a_connector_address_never_opens_the_app(): void
    {
        config(['gap.connector_emails' => 'Gerald.Gyss@gmail.com']);
        $this->googleReturns('gerald.gyss@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        $this->get('/login')->assertSee('sert seulement à relier Claude');

        // Même avec une session ouverte : fermée à la première page, dans le panneau comme dans les autres routes.
        $user = User::query()->forceCreate(['name' => 'Gérald', 'email' => 'gerald.gyss@gmail.com']);
        foreach (['/', '/taches/liste', '/reglages/connexions', '/agenda/connexion', '/reglages/extension-chrome.zip'] as $path) {
            $this->actingAs($user)->get($path)->assertRedirect('/login');
            $this->assertGuest();
        }
        $this->actingAs($user)->post('/notifications/abonnement', [])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertFalse($user->isAllowed());
    }

    public function test_an_unverified_address_is_refused(): void
    {
        $this->googleReturns('gerald@hybride-conseil.fr', verified: false);

        $this->get('/auth/google/callback')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_cancelled_google_screen_goes_back_to_login(): void
    {
        $this->get('/auth/google/callback?error=access_denied')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_an_account_that_is_no_longer_allowed_cannot_open_the_app(): void
    {
        $this->signIn();
        config(['gap.allowed_email' => 'autre@hybride-conseil.fr']);

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }
}
