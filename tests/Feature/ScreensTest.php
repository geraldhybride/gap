<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Security;
use App\Models\Client;
use App\Models\Task;
use App\Services\Security\TemporaryAccess;
use App\Support\DashboardCards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_the_day_and_the_rail(): void
    {
        $this->signIn();
        $client = Client::create(['name' => 'Mairie de Test']);
        Task::create(['name' => 'Rappeler la mairie', 'client_id' => $client->id, 'track' => TaskTrack::ToPlan, 'due_on' => today()->subDay()]);
        Task::create(['name' => 'Préparer la réunion', 'track' => TaskTrack::ToPlan, 'due_on' => today()->addDays(3)]);
        Task::create(['name' => 'Idée à trier']);
        Task::create(['name' => 'Déjà finie', 'state' => TaskState::Done, 'due_on' => today()]);

        $this->get('/')->assertOk()
            ->assertSee('Bonjour Gérald')
            ->assertDontSee('Construction de GAP')
            ->assertSee('À faire aujourd\'hui')
            ->assertSeeInOrder(['À faire aujourd\'hui', 'Rappeler la mairie', 'Mairie de Test', '7 prochains jours', 'Préparer la réunion', 'Inbox à trier', 'Idée à trier'])
            ->assertDontSee('Déjà finie')
            ->assertSee('Temps de la semaine par client')
            ->assertSee('Terminées cette semaine')
            ->assertSee('filters%5Bdue%5D%5Bvalue%5D=late', false)
            ->assertSee('lb-rail', false)
            ->assertSee('Comptes rendus')
            ->assertSee('css/gap/theme.css', false);
    }

    public function test_home_cards_can_be_customised(): void
    {
        $user = $this->signIn();
        Task::create(['name' => 'Urgence du jour', 'state' => TaskState::Urgent, 'track' => TaskTrack::ToPlan]);

        $this->get('/')->assertOk()->assertSee('Personnaliser')->assertDontSee('Urgence du jour');

        Livewire::test(Dashboard::class)
            ->set('editing', true)
            ->assertSee('Réserve de cartes')
            ->assertSee('Urgentes')
            ->call('saveLayout', ['urgent', 'kpis', 'inconnue', 'urgent'])
            ->assertSet('editing', false);

        $this->assertSame(['urgent', 'kpis'], DashboardCards::chosen($user->fresh()));
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Urgentes', 'Urgence du jour', 'Dans l\'Inbox, à trier'])
            ->assertDontSee('7 prochains jours');

        Livewire::test(Dashboard::class)->set('editing', true)->call('saveLayout', ['kpis'], true);
        $this->assertFalse(DashboardCards::hasPersonalLayout($user->fresh()));
        $this->assertSame(DashboardCards::DEFAULT, DashboardCards::chosen($user->fresh()));
    }

    public function test_every_card_has_its_view(): void
    {
        foreach (array_keys(DashboardCards::CARDS) as $key) {
            $this->assertFileExists(resource_path('views/filament/pages/dashboard/'.$key.'.blade.php'));
        }
    }

    public function test_security_and_changelog_pages_open(): void
    {
        $this->signIn();

        $this->get('/securite')->assertOk()->assertSee('Blocage hors France')->assertSee('Cette connexion');
        $this->get('/nouveautes')->assertOk()->assertSee('0.1.0')->assertSee('Lien de secours')
            ->assertSee('Changements par jour')->assertDontSee('Mises à jour par jour')->assertSee('lb-stk-added', false);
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
