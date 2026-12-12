<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Models\HmClient;
use App\Models\Task;
use App\Services\Notion\NotionImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reprise des tâches de Notion : correspondances proposées, essai sans écriture, import relançable. */
class NotionImportTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/gap-notion-'.uniqid();
        mkdir($this->dir);
        file_put_contents($this->dir.'/taches.json', json_encode([
            'colonnes' => ['url', 'cree_le', 'nom', 'client', 'etat', 'suivi', 'echeance', 'type', 'action', 'canal', 'ld'],
            'taches' => [
                ['https://app.notion.com/p/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', '2023-12-27 09:38:41Z', 'Problème RGAA', 'CANET EN ROUSSILLON', 'Pas commencé', 'En production', '2026-12-31', 'CDP', '⏱️RDV', 'Téléphone', 20],
                ['https://app.notion.com/p/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', '2025-05-12 08:47:22Z', 'HC > suivi dossiers équipe', 'HC', 'Archivé', null, null, 'CDO', 'Gestion', null, null],
                ['https://app.notion.com/p/cccccccccccccccccccccccccccccccc', '2026-04-30 07:40:41Z', 'MATOMO > plus de stats', 'MATOMO', 'Pas commencé', 'À planifier', null, null, null, null, null],
                ['https://app.notion.com/p/dddddddddddddddddddddddddddddddd', '2026-08-21 14:16:05Z', null, null, 'Pas commencé', null, null, null, null, null, null],
            ],
        ]));
        HmClient::create(['id' => 5, 'name' => 'Mairie de Canet-en-Roussillon', 'sites' => [['nom' => 'Canet', 'adresse' => 'https://www.canetenroussillon.fr', 'statut' => 'active']]]);
        HmClient::create(['id' => 9, 'name' => 'Boitaclous', 'sites' => []]);
    }

    public function test_mapping_proposal_links_hm_internal_and_new_clients(): void
    {
        $this->artisan('gap:import-notion', ['fichier' => $this->dir.'/taches.json', '--proposer' => true])->assertSuccessful();

        $mapping = json_decode(file_get_contents($this->dir.'/correspondances.json'), true);
        $this->assertSame(['choix' => 'hm', 'hm_id' => 5, 'hm_nom' => 'Mairie de Canet-en-Roussillon', 'confiance' => 'sûr', 'autre' => null, 'taches' => 1], $mapping['CANET EN ROUSSILLON']);
        $this->assertSame('interne', $mapping['HC']['choix']);
        $this->assertSame(['choix' => 'nouveau', 'nom' => 'Matomo', 'taches' => 1], $mapping['MATOMO']);
        $this->assertSame(0, Task::count());
    }

    public function test_dry_run_writes_nothing_and_import_keeps_notion_data(): void
    {
        $file = $this->dir.'/taches.json';
        $this->artisan('gap:import-notion', ['fichier' => $file, '--proposer' => true]);
        $this->artisan('gap:import-notion', ['fichier' => $file, '--limite' => 2])->expectsOutputToContain('rien n\'est écrit')->assertSuccessful();
        $this->assertSame(0, Task::count());

        $this->artisan('gap:import-notion', ['fichier' => $file, '--confirmer' => true])->expectsOutputToContain('4 tâche(s) créée(s), 2 client(s) créé(s)')->assertSuccessful();

        $rgaa = Task::query()->where('notion_id', str_repeat('a', 32))->firstOrFail();
        $this->assertSame('Problème RGAA', $rgaa->name);
        $this->assertSame(5, $rgaa->client->hm_client_id);
        $this->assertSame(TaskTrack::InProduction, $rgaa->track);
        $this->assertSame('2026-12-31', $rgaa->due_on->toDateString());
        $this->assertSame('2023-12-27', $rgaa->created_at->toDateString());
        $this->assertSame('20', (string) $rgaa->notion_lead_time);
        $this->assertSame('RDV', $rgaa->action->label);
        $this->assertSame('Téléphone', $rgaa->channel->label);
        $this->assertSame('https://app.notion.com/p/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $rgaa->notion_url);

        $archived = Task::query()->where('notion_id', str_repeat('b', 32))->firstOrFail();
        $this->assertSame(TaskState::Archived, $archived->state);
        $this->assertTrue($archived->client->is_internal);

        $this->assertSame('(sans titre)', Task::query()->where('notion_id', str_repeat('d', 32))->value('name'));
        $this->assertTrue(Client::query()->where('name', 'Matomo')->whereNull('hm_client_id')->exists());

        // Relancé : rien en double.
        $this->artisan('gap:import-notion', ['fichier' => $file, '--confirmer' => true])->expectsOutputToContain('0 tâche(s) créée(s)');
        $this->assertSame(4, Task::count());
    }

    public function test_import_refuses_without_mapping(): void
    {
        $this->artisan('gap:import-notion', ['fichier' => $this->dir.'/taches.json'])->assertFailed();
    }

    public function test_score_prefers_the_right_hm_client(): void
    {
        $canet = HmClient::find(5);
        $this->assertSame(1.0, NotionImport::score('CANET EN ROUSSILLON', $canet));
        $this->assertLessThan(0.5, NotionImport::score('BOITACLOUS', $canet));
        $this->assertSame('Mairie de St Paul Fenouillet', NotionImport::niceName('MAIRIE DE ST PAUL FENOUILLET'));
        $this->assertSame('SDIS 66', NotionImport::niceName('SDIS 66'));
        $this->assertSame('FFP', NotionImport::niceName('FFP'));
        $this->assertSame('Pilote Drone', NotionImport::niceName('PILOTE DRONE'));

        HmClient::create(['id' => 399, 'name' => 'MAIRIE DE THEZAN LES BEZIERS', 'sites' => []]);
        HmClient::create(['id' => 488, 'name' => 'MAIRIE DE THEZA', 'sites' => []]);
        $this->assertSame(1.0, NotionImport::score('THEZA', HmClient::find(488)));
        $this->assertSame(0.99, NotionImport::score('THEZA', HmClient::find(399)));
    }
}
