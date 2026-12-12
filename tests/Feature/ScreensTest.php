<?php

namespace Tests\Feature;

use App\Filament\Pages\Security;
use App\Services\Security\TemporaryAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_the_steps_and_the_rail(): void
    {
        $this->signIn();

        $this->get('/')->assertOk()
            ->assertSee('Bonjour Gérald')
            ->assertSee('Construction de GAP')
            ->assertSee('Clients et tâches')
            ->assertSee('lb-rail', false)
            ->assertSee('Agenda (bientôt disponible)', false)
            ->assertSee('css/gap/theme.css', false);
    }

    public function test_security_and_changelog_pages_open(): void
    {
        $this->signIn();

        $this->get('/securite')->assertOk()->assertSee('Blocage hors France')->assertSee('Cette connexion');
        $this->get('/nouveautes')->assertOk()->assertSee('0.1.0')->assertSee('Lien de secours');
    }

    public function test_the_security_page_creates_a_rescue_link_shown_once(): void
    {
        $this->signIn();

        Livewire::test(Security::class)
            ->callAction('newLink')
            ->assertSee('/acces-secours/');

        $this->assertTrue(TemporaryAccess::exists());
    }
}
