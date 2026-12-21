<?php

namespace Tests\Feature;

use App\Filament\Pages\TaskBoard;
use App\Filament\Support\TaskForm;
use App\Models\Client;
use App\Models\HmClient;
use App\Models\HmOrder;
use App\Models\Task;
use App\Services\Hm\HmSettings;
use App\Services\Hm\HmSyncer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.11.0 : bons de commande actifs des clients (lus dans HM) et lien d'une tâche vers l'un d'eux. */
class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private array $orders;

    private bool $oldHm = false;

    protected function setUp(): void
    {
        parent::setUp();
        HmSettings::setUrl('https://hybride.app');
        HmSettings::setApiKey('hmgap_essai');
        $this->orders = [
            ['id' => 501, 'numero' => 'P-501', 'titre' => 'Refonte', 'statut' => '3 - En production', 'categorie' => 'Digital', 'debut' => '2026-12-01', 'echeance' => '2027-01-15', 'chef_de_projet' => 'Gérald'],
            ['id' => 502, 'numero' => 'P-502', 'titre' => 'Maintenance', 'statut' => '2 - En commande', 'categorie' => 'Récurrence', 'debut' => null, 'echeance' => null, 'chef_de_projet' => null],
        ];
        Http::fake(fn () => Http::response(['clients' => $this->oldHm ? [
            ['id' => 7, 'nom' => 'Camping Al Sol', 'sites' => []],
            ['id' => 8, 'nom' => 'Boulangerie', 'sites' => []],
        ] : [
            ['id' => 7, 'nom' => 'Camping Al Sol', 'frontiva_id' => 10, 'lien' => 'https://hybride.app/admin/clients/7', 'sites' => [], 'bons_de_commande' => $this->orders],
            ['id' => 8, 'nom' => 'Boulangerie', 'frontiva_id' => 20, 'lien' => null, 'sites' => [], 'bons_de_commande' => []],
        ]]));
    }

    public function test_sync_copies_orders_and_keeps_those_no_longer_active(): void
    {
        $result = app(HmSyncer::class)->sync();

        $this->assertSame(2, $result['orders']);
        $this->assertSame('P-501', HmOrder::find(501)->number);
        $this->assertSame(7, HmOrder::find(501)->hm_client_id);
        $this->assertSame('2027-01-15', HmOrder::find(501)->deadline_on->toDateString());

        array_pop($this->orders);
        app(HmSyncer::class)->sync();
        $this->assertNull(HmOrder::find(501)->missing_since);
        $this->assertNotNull(HmOrder::find(502)->missing_since);
    }

    public function test_an_older_hm_without_orders_leaves_them_untouched(): void
    {
        app(HmSyncer::class)->sync();
        $this->oldHm = true;

        $this->assertNull(app(HmSyncer::class)->sync()['orders']);
        $this->assertSame(0, HmOrder::query()->whereNotNull('missing_since')->count());
    }

    public function test_a_task_links_one_of_its_clients_orders(): void
    {
        $this->signIn();
        app(HmSyncer::class)->sync();
        $client = Client::create(['name' => 'Camping Al Sol', 'hm_client_id' => 7]);
        $other = Client::create(['name' => 'Boulangerie', 'hm_client_id' => 8]);
        $task = Task::create(['name' => 'Maquette', 'client_id' => $client->id]);

        $this->assertSame([501, 502], array_keys(TaskForm::orderChoices($client->id)));
        $this->assertSame([], TaskForm::orderChoices($other->id));

        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['hm_order_id' => 501])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame(501, $task->fresh()->hm_order_id);

        Livewire::test(TaskBoard::class)->assertSee('BC P-501');
        $this->assertSame(501, $task->fresh()->duplicate()->hm_order_id);

        // Changer de client retire le bon de commande de l'ancien.
        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['client_id' => $other->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertNull($task->fresh()->hm_order_id);
    }

    public function test_an_order_no_longer_active_stays_shown_on_its_task(): void
    {
        app(HmSyncer::class)->sync();
        $client = Client::create(['name' => 'Camping Al Sol', 'hm_client_id' => 7]);
        HmOrder::whereKey(502)->update(['missing_since' => now()]);

        $this->assertSame([501], array_keys(TaskForm::orderChoices($client->id)));
        $this->assertSame([501, 502], array_keys(TaskForm::orderChoices($client->id, 502)));
        $this->assertStringContainsString('plus actif', TaskForm::orderChoices($client->id, 502)[502]);
        $this->assertInstanceOf(HmClient::class, HmOrder::find(501)->hmClient);
    }
}
