<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\TaskState;
use App\Filament\Pages\TaskBoard;
use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\ClientNotes\Pages\EditClientNote;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Projects\Pages\ManageProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\HmOrder;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Task;
use App\Services\Time\TimeTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.13.0 : projets d'un client, qui regroupent des tâches et des notes. */
class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Client $other;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        $this->client = Client::create(['name' => 'Camping Al Sol']);
        $this->other = Client::create(['name' => 'Boulangerie']);
        $this->project = Project::create(['name' => 'Refonte du site', 'client_id' => $this->client->id]);
    }

    private function note(array $data = []): ClientNote
    {
        return ClientNote::create($data + ['client_id' => $this->client->id, 'title' => 'Réunion', 'body' => '<p>Points vus</p>', 'occurred_on' => '2026-12-20']);
    }

    public function test_a_project_is_created_by_hand_without_order(): void
    {
        Livewire::test(ManageProjects::class)
            ->callAction('create', ['name' => 'Campagne', 'client_id' => $this->other->id, 'status' => 'planned', 'starts_on' => '2027-01-04', 'ends_on' => '2027-02-01'])
            ->assertHasNoActionErrors();

        $project = Project::firstWhere('name', 'Campagne');
        $this->assertSame(ProjectStatus::Planned, $project->status);
        $this->assertNull($project->hm_order_id);
        $this->assertSame('2027-02-01', $project->ends_on->toDateString());

        Livewire::test(ManageProjects::class)
            ->callAction('create', ['name' => 'Sans client', 'status' => 'active', 'starts_on' => '2027-02-01', 'ends_on' => '2027-01-01'])
            ->assertHasActionErrors(['client_id', 'ends_on']);
    }

    public function test_the_order_must_belong_to_the_client(): void
    {
        HmOrder::create(['id' => 501, 'hm_client_id' => 7, 'number' => 'P-501']);
        $this->assertNull(Project::create(['name' => 'X', 'client_id' => $this->client->id, 'hm_order_id' => 501])->hm_order_id);
    }

    public function test_task_and_note_only_accept_a_project_of_their_client(): void
    {
        $task = Task::create(['name' => 'Maquette', 'client_id' => $this->client->id, 'project_id' => $this->project->id]);
        $note = $this->note(['project_id' => $this->project->id]);
        $this->assertSame($this->project->id, $task->fresh()->project_id);
        $this->assertSame($this->project->id, $note->fresh()->project_id);

        $task->update(['client_id' => $this->other->id]);
        $note->update(['client_id' => $this->other->id]);
        $this->assertNull($task->fresh()->project_id);
        $this->assertNull($note->fresh()->project_id);

        $this->assertNull(Task::create(['name' => 'Y', 'client_id' => $this->other->id, 'project_id' => $this->project->id])->project_id);
        // Sans client, la tâche prend celui du projet.
        $this->assertSame($this->client->id, Task::create(['name' => 'Z', 'project_id' => $this->project->id])->client_id);
    }

    public function test_the_client_is_locked_once_something_is_linked(): void
    {
        $this->project->update(['client_id' => $this->other->id]);
        $this->project->update(['client_id' => $this->client->id]);
        $this->note(['project_id' => $this->project->id]);

        $this->expectException(ValidationException::class);
        $this->project->update(['client_id' => $this->other->id]);
    }

    public function test_deleting_a_project_keeps_its_tasks_and_notes(): void
    {
        $task = Task::create(['name' => 'Maquette', 'project_id' => $this->project->id]);
        $note = $this->note(['project_id' => $this->project->id]);

        Livewire::test(ViewProject::class, ['record' => $this->project->id])->callAction('delete');

        $this->assertModelMissing($this->project);
        $this->assertNull($task->fresh()->project_id);
        $this->assertNull($note->fresh()->project_id);
    }

    public function test_the_task_form_links_and_unlinks_a_project(): void
    {
        $task = Task::create(['name' => 'Maquette', 'client_id' => $this->client->id]);
        $edit = fn (array $data) => Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $task->id])
            ->setActionData($data)->callMountedAction()->assertHasNoActionErrors();

        $edit(['project_id' => $this->project->id]);
        $this->assertSame($this->project->id, $task->fresh()->project_id);
        // Un projet terminé reste sur la tâche quand on l'enregistre pour autre chose.
        $this->project->update(['status' => ProjectStatus::Done]);
        $edit(['summary' => 'vu']);
        $this->assertSame($this->project->id, $task->fresh()->project_id);
        $this->assertSame($this->project->id, $task->fresh()->duplicate()->project_id);
        $edit(['project_id' => null]);
        $this->assertNull($task->fresh()->project_id);
    }

    public function test_the_note_page_links_a_project_and_opens_prefilled(): void
    {
        $note = $this->note();
        Livewire::test(EditClientNote::class, ['record' => $note->id])->fillForm(['project_id' => $this->project->id])->call('autosave')->assertHasNoFormErrors();
        $this->assertSame($this->project->id, $note->fresh()->project_id);
        // Rouvrir puis enregistrer garde le projet ; changer de client l'enlève.
        Livewire::test(EditClientNote::class, ['record' => $note->id])->fillForm(['title' => 'Réunion 2'])->call('autosave');
        $this->assertSame($this->project->id, $note->fresh()->project_id);
        Livewire::test(EditClientNote::class, ['record' => $note->id])->set('data.client_id', $this->other->id)->call('autosave');
        $this->assertNull($note->fresh()->project_id);

        $this->get(ClientNoteResource::getUrl('create', ['projet' => $this->project->id]))->assertOk()->assertSee('Refonte du site');
    }

    public function test_the_project_page_shows_progress_time_commitments_and_notes(): void
    {
        $this->travelTo('2026-12-23 09:00');
        $open = Task::create(['name' => 'Maquette', 'project_id' => $this->project->id, 'planned_minutes' => 120, 'promised_on' => '2027-01-15']);
        Task::create(['name' => 'Devis', 'project_id' => $this->project->id, 'state' => TaskState::Done]);
        Task::create(['name' => 'Tâche hors projet', 'client_id' => $this->client->id, 'planned_minutes' => 60, 'promised_on' => '2027-01-10']);
        app(TimeTracker::class)->log($open, $this->client, now()->toImmutable()->subHour(), 45);
        $this->note(['project_id' => $this->project->id]);

        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))->assertOk()
            ->assertSee('50 %')->assertSee('45 min')->assertSee('Prochains engagements')->assertSee('15/01/2027')
            ->assertSee('1 terminée')->assertSee('Réunion')->assertDontSee('Tâche hors projet');

        Livewire::test(ManageProjects::class)->assertCanSeeTableRecords([$this->project])->assertSee('1 / 2 (50 %)');
    }

    public function test_the_project_page_creates_attaches_and_detaches(): void
    {
        $free = Task::create(['name' => 'Existante', 'client_id' => $this->client->id]);
        $foreign = Task::create(['name' => 'Autre client', 'client_id' => $this->other->id]);
        $note = $this->note();
        $page = fn () => Livewire::test(ViewProject::class, ['record' => $this->project->id]);

        $page()->callAction('newTask', ['name' => 'Intégration'])->assertHasNoActionErrors();
        $created = Task::firstWhere('name', 'Intégration');
        $this->assertSame([$this->project->id, $this->client->id], [$created->project_id, $created->client_id]);

        $page()->callAction('attach', ['tasks' => [$free->id], 'notes' => [$note->id]])->assertHasNoActionErrors();
        $this->assertSame($this->project->id, $free->fresh()->project_id);
        $this->assertSame($this->project->id, $note->fresh()->project_id);
        $page()->callAction('attach', ['tasks' => [$foreign->id]]);
        $this->assertNull($foreign->fresh()->project_id);

        $page()->call('detachTask', $free->id)->call('detachNote', $note->id);
        $this->assertNull($free->fresh()->project_id);
        $this->assertNull($note->fresh()->project_id);
    }

    public function test_finishing_warns_and_leaves_open_tasks_untouched(): void
    {
        $task = Task::create(['name' => 'Maquette', 'project_id' => $this->project->id]);

        Livewire::test(ViewProject::class, ['record' => $this->project->id])
            ->mountAction('finish')->assertMountedActionModalSee('1 tâche est encore ouverte')->callMountedAction();

        $this->assertSame(ProjectStatus::Done, $this->project->fresh()->status);
        $this->assertTrue($task->fresh()->state->isOpen());
        $this->assertSame([], Project::choices($this->client->id));

        Livewire::test(ViewProject::class, ['record' => $this->project->id])->callAction('reopen');
        $this->assertSame(ProjectStatus::Active, $this->project->fresh()->status);
    }

    public function test_cards_list_and_board_show_and_filter_by_project(): void
    {
        $in = Task::create(['name' => 'Maquette', 'project_id' => $this->project->id]);
        $out = Task::create(['name' => 'Sans projet', 'client_id' => $this->client->id]);
        $elsewhere = Project::create(['name' => 'Campagne', 'client_id' => $this->other->id]);
        Task::create(['name' => 'Affiches', 'project_id' => $elsewhere->id]);

        Livewire::test(TaskBoard::class)->assertSee('gt-card-project', false)->assertSee('Projet : Refonte du site')
            ->set('projectId', $this->project->id)->assertSee('Maquette')->assertDontSee('Sans projet')->assertDontSee('Affiches')
            // Un projet d'un autre client que celui choisi quitte le filtre.
            ->set('clientId', $this->other->id)->assertSet('projectId', null)->assertSee('Affiches');
        Livewire::withQueryParams(['projet' => 9999])->test(TaskBoard::class)->assertSet('projectId', null)->assertSee('Sans projet');

        Livewire::test(ManageTasks::class)->filterTable('project_id', [$this->project->id])
            ->assertCanSeeTableRecords([$in])->assertCanNotSeeTableRecords([$out]);
    }

    public function test_the_client_page_lists_projects_and_opens_the_creation(): void
    {
        Task::create(['name' => 'Devis', 'project_id' => $this->project->id, 'state' => TaskState::Done]);
        Project::create(['name' => 'Campagne ailleurs', 'client_id' => $this->other->id]);

        $this->get(ClientResource::getUrl('view', ['record' => $this->client]))->assertOk()
            ->assertSee('Projets (1)')->assertSee('Refonte du site')->assertSee('1 / 1 (100 %)')->assertDontSee('Campagne ailleurs')
            ->assertSee('/projets?action=create', false);

        Livewire::test(ManageProjects::class)->mountAction('create', ['client' => $this->client->id])
            ->assertActionDataSet(['client_id' => $this->client->id])
            ->setActionData(['name' => 'Maintenance'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame($this->client->id, Project::firstWhere('name', 'Maintenance')->client_id);
    }

    public function test_links_are_added_to_a_project_and_must_be_web_addresses(): void
    {
        $page = fn () => Livewire::test(ViewProject::class, ['record' => $this->project->id]);

        $page()->callAction('addLink', ['url' => 'www.figma.com/maquette', 'name' => ''])->assertHasNoActionErrors();
        $link = $this->project->documents()->sole();
        $this->assertSame(['https://www.figma.com/maquette', 'www.figma.com'], [$link->url, $link->name]);

        foreach (['javascript:alert(1)', 'data:text/html,x', 'file:///c:/x', 'bonjour', 'ftp://exemple.fr/x'] as $bad) {
            $page()->callAction('addLink', ['url' => $bad])->assertHasActionErrors(['url']);
        }
        $this->assertSame('https://exemple.fr/été 2027?a=1', ProjectDocument::normalizeUrl(' https://exemple.fr/été 2027?a=1 '));

        $page()->callAction('editDocument', ['name' => 'Maquette Figma', 'url' => 'https://figma.com/v2'], ['document' => $link->id])->assertHasNoActionErrors();
        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))->assertOk()
            ->assertSee('Liens et documents (1)')->assertSee('Maquette Figma')->assertSee('https://figma.com/v2', false);
        $this->get(route('projects.file', $link))->assertNotFound();
    }

    public function test_files_are_added_opened_and_erased_with_their_project(): void
    {
        Storage::fake(ClientNote::DISK);
        $disk = Storage::disk(ClientNote::DISK);
        $page = fn (Project $project) => Livewire::test(ViewProject::class, ['record' => $project->id]);

        $page($this->project)->callAction('addFiles', ['files' => [
            UploadedFile::fake()->create('devis signé.pdf', 120, 'application/pdf'), UploadedFile::fake()->image('logo.png'),
        ]])->assertHasNoActionErrors();
        $this->assertEqualsCanonicalizing(['devis signé.pdf', 'logo.png'], $this->project->documents()->pluck('name')->all());
        $page($this->project)->callAction('addFiles', ['files' => [UploadedFile::fake()->create('virus.exe', 5, 'application/x-msdownload')]])->assertHasActionErrors();

        [$pdf, $png] = [ProjectDocument::firstWhere('name', 'devis signé.pdf'), ProjectDocument::firstWhere('name', 'logo.png')];
        $disk->assertExists([$pdf->path, $png->path]);
        $this->assertStringStartsWith('projets/'.$this->project->id.'/', $pdf->path);
        $this->get($png->href())->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        // Renommé sans extension : elle revient au téléchargement.
        $page($this->project)->callAction('editDocument', ['name' => 'Logo 2027'], ['document' => $png->id])->assertHasNoActionErrors();
        $this->assertStringContainsString('Logo 2027.png', $this->get($png->href())->headers->get('Content-Disposition'));

        // Document d'un autre projet : intouchable d'ici.
        $elsewhere = Project::create(['name' => 'Campagne', 'client_id' => $this->other->id]);
        $this->assertThrows(fn () => $page($elsewhere)->callAction('deleteDocument', arguments: ['document' => $pdf->id]));
        $disk->assertExists($pdf->path);

        $page($this->project)->callAction('deleteDocument', arguments: ['document' => $pdf->id]);
        $disk->assertMissing($pdf->path);
        $this->client->delete();
        $disk->assertMissing($png->path);
        $this->assertSame(0, ProjectDocument::count());
    }

    public function test_a_file_needs_a_connected_account(): void
    {
        $document = $this->project->documents()->create(['name' => 'a.pdf', 'path' => 'projets/1/a.pdf']);
        auth()->logout();
        $this->get($document->href())->assertRedirect();
    }
}
