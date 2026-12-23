<?php

namespace Tests\Feature;

use App\Enums\ObjectiveStatus;
use App\Enums\ProjectStatus;
use App\Enums\TaskState;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\TaskBoard;
use App\Filament\Pages\Tasks;
use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Filament\Resources\Objectives\Pages\ManageObjectives;
use App\Filament\Resources\Objectives\Pages\ViewObjective;
use App\Filament\Resources\Projects\Pages\ManageProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Models\Client;
use App\Models\Objective;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.16.0 : objectifs, au-dessus des projets, sur plusieurs clients. */
class ObjectivesTest extends TestCase
{
    use RefreshDatabase;

    private Objective $objective;

    private Client $camping;

    private Client $bakery;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        $this->objective = Objective::create(['name' => 'Migration serveur']);
        $this->camping = Client::create(['name' => 'Camping Al Sol']);
        $this->bakery = Client::create(['name' => 'Boulangerie']);
        $this->project = Project::create(['name' => 'Bascule du site', 'client_id' => $this->camping->id]);
    }

    private function names(Objective $objective): array
    {
        return $objective->allTasks()->orderBy('name')->pluck('name')->all();
    }

    public function test_an_objective_is_created_without_client(): void
    {
        Livewire::test(ManageObjectives::class)
            ->callAction('create', ['name' => 'Développement outil', 'outcome' => 'GAP remplace Notion', 'status' => 'planned', 'target_on' => '2027-06-30'])
            ->assertHasNoActionErrors();

        $objective = Objective::firstWhere('name', 'Développement outil');
        $this->assertSame(ObjectiveStatus::Planned, $objective->status);
        $this->assertSame('2027-06-30', $objective->target_on->toDateString());

        Livewire::test(ManageObjectives::class)->callAction('create', ['name' => '', 'status' => 'active'])->assertHasActionErrors(['name']);
        $this->objective->update(['status' => ObjectiveStatus::Dropped]);
        Livewire::test(ManageObjectives::class)->assertCanSeeTableRecords([$objective])->assertCanNotSeeTableRecords([$this->objective])
            ->set('activeTab', 'tous')->assertCanSeeTableRecords([$objective, $this->objective]);
    }

    public function test_tasks_follow_the_objective_of_their_project(): void
    {
        $other = Objective::create(['name' => 'Autre cap']);
        Task::create(['name' => 'A directe', 'client_id' => $this->bakery->id, 'objective_id' => $this->objective->id]);
        Task::create(['name' => 'B du projet', 'project_id' => $this->project->id]);
        Task::create(['name' => 'C du projet, autre cap', 'project_id' => $this->project->id, 'objective_id' => $other->id]);
        Task::create(['name' => 'D sans objectif']);

        $this->assertSame(['A directe'], $this->names($this->objective));
        $this->assertSame(['C du projet, autre cap'], $this->names($other), 'Le projet n\'a pas d\'objectif : celui de la tâche compte.');

        $this->project->update(['objective_id' => $this->objective->id]);
        $this->assertSame(['A directe', 'B du projet', 'C du projet, autre cap'], $this->names($this->objective));
        $this->assertSame([], $this->names($other), 'L\'objectif du projet l\'emporte : jamais compté deux fois.');
    }

    public function test_the_page_shows_progress_and_open_tasks_by_client(): void
    {
        $this->objective->update(['outcome' => 'Tous les sites déplacés', 'target_on' => '2020-01-01']);
        $this->project->update(['objective_id' => $this->objective->id]);
        $task = Task::create(['name' => 'Copier la base', 'project_id' => $this->project->id, 'planned_minutes' => 120]);
        Task::create(['name' => 'Basculer le DNS', 'client_id' => $this->bakery->id, 'objective_id' => $this->objective->id]);
        Task::create(['name' => 'Choisir l\'hébergeur', 'objective_id' => $this->objective->id, 'state' => TaskState::Done]);
        TimeEntry::create(['task_id' => $task->id, 'client_id' => $this->camping->id, 'started_at' => now()->subHours(2), 'ended_at' => now()->subHour(), 'minutes' => 60]);

        $this->assertSame(['total' => 3, 'done' => 1, 'planned' => 120, 'spent' => 60], $this->objective->figures());
        $this->assertSame('1 / 3 (33 %)', $this->objective->progressLabel());

        $this->get(ObjectiveResource::getUrl('view', ['record' => $this->objective]))->assertOk()
            ->assertSee('33 %')->assertSee('Tous les sites déplacés')->assertSee('(dépassée)')
            ->assertSeeInOrder(['Bascule du site', 'Tâches ouvertes (2)', 'Boulangerie', 'Basculer le DNS', 'Camping Al Sol', 'Copier la base', '1 terminée']);
        $this->get(ObjectiveResource::getUrl())->assertOk()->assertSee('1 / 3 (33 %)');
        $this->get(ProjectResource::getUrl('view', ['record' => $this->project]))->assertOk()->assertSee('Migration serveur');
    }

    public function test_attach_and_detach_projects_and_tasks_of_any_client(): void
    {
        $inProject = Task::create(['name' => 'Copier la base', 'project_id' => $this->project->id]);
        $free = Task::create(['name' => 'Basculer le DNS', 'client_id' => $this->bakery->id]);
        $page = fn () => Livewire::test(ViewObjective::class, ['record' => $this->objective->id]);

        $page()->callAction('attach', ['projects' => [$this->project->id], 'tasks' => [$free->id]])->assertHasNoActionErrors();
        $this->assertSame(['Basculer le DNS', 'Copier la base'], $this->names($this->objective));
        $this->assertNull($inProject->fresh()->objective_id, 'La tâche suit son projet.');

        $page()->call('detachTask', $free->id)->call('detachProject', $this->project->id);
        $this->assertSame([], $this->names($this->objective));
        $this->assertModelExists($free);

        $page()->callAction('newTask', ['name' => 'Prévenir les clients', 'track' => 'inbox', 'state' => 'not_started'])->assertHasNoActionErrors();
        $this->assertSame(['Prévenir les clients'], $this->names($this->objective));

        $this->expectException(ModelNotFoundException::class);
        $page()->call('detachTask', $free->id);
    }

    public function test_an_objective_is_achieved_and_reopened_without_touching_its_tasks(): void
    {
        $task = Task::create(['name' => 'Ouverte', 'objective_id' => $this->objective->id]);
        $this->assertStringContainsString('1 tâche est encore ouverte', $this->objective->openTasksWarning());

        Livewire::test(ViewObjective::class, ['record' => $this->objective->id])->callAction('achieve');
        $this->assertSame(ObjectiveStatus::Achieved, $this->objective->fresh()->status);
        $this->assertTrue($task->fresh()->state->isOpen());
        $this->assertSame([], Objective::choices());
        $this->assertSame([$this->objective->id => 'Migration serveur (atteint)'], Objective::choices($this->objective->id));

        Livewire::test(ViewObjective::class, ['record' => $this->objective->id])->callAction('reopen');
        $this->assertSame(ObjectiveStatus::Active, $this->objective->fresh()->status);
    }

    public function test_deleting_an_objective_keeps_its_projects_and_tasks(): void
    {
        $this->project->update(['objective_id' => $this->objective->id]);
        $task = Task::create(['name' => 'Directe', 'objective_id' => $this->objective->id]);

        Livewire::test(ViewObjective::class, ['record' => $this->objective->id])->callAction('delete');

        $this->assertModelMissing($this->objective);
        $this->assertNull($this->project->fresh()->objective_id);
        $this->assertNull($task->fresh()->objective_id);
    }

    public function test_the_task_and_project_forms_carry_the_objective(): void
    {
        $task = Task::create(['name' => 'Maquette', 'client_id' => $this->camping->id]);
        $edit = fn (array $data) => Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $task->id])
            ->setActionData($data)->callMountedAction()->assertHasNoActionErrors();

        $edit(['objective_id' => $this->objective->id]);
        $this->assertSame($this->objective->id, $task->fresh()->objective_id);
        $this->objective->update(['status' => ObjectiveStatus::Achieved]);
        $edit(['summary' => 'vu']);
        $this->assertSame($this->objective->id, $task->fresh()->objective_id, 'Un objectif atteint reste sur la tâche.');
        $this->assertSame($this->objective->id, $task->fresh()->duplicate()->objective_id);
        $edit(['objective_id' => null]);
        $this->assertNull($task->fresh()->objective_id);

        $this->objective->update(['status' => ObjectiveStatus::Active]);
        Livewire::test(ManageProjects::class)
            ->callAction('create', ['name' => 'Bascule 2', 'client_id' => $this->bakery->id, 'status' => ProjectStatus::Active->value, 'objective_id' => $this->objective->id])
            ->assertHasNoActionErrors();
        $project = Project::firstWhere('name', 'Bascule 2');
        $this->assertSame($this->objective->id, $project->objective_id);

        // La tâche d'un projet qui a un objectif l'affiche, sans champ à remplir.
        $inside = Task::create(['name' => 'Dedans', 'project_id' => $project->id]);
        Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $inside->id])
            ->assertMountedActionModalSee('Objectif : Migration serveur (celui du projet)');
    }

    // ---- 0.16.1 : Liste, Kanban, accueil ----

    public function test_the_list_filters_and_groups_by_objective(): void
    {
        $this->project->update(['objective_id' => $this->objective->id]);
        $viaProject = Task::create(['name' => 'Via projet', 'project_id' => $this->project->id]);
        $direct = Task::create(['name' => 'Directe', 'objective_id' => $this->objective->id]);
        $none = Task::create(['name' => 'Sans']);

        Livewire::test(ManageTasks::class)
            ->filterTable('objective', [$this->objective->id])
            ->assertCanSeeTableRecords([$viaProject, $direct])->assertCanNotSeeTableRecords([$none])
            ->resetTableFilters()
            ->set('tableGrouping', 'effective_objective:asc')
            ->assertCanSeeTableRecords([$viaProject, $direct, $none])
            ->assertSeeInOrder(['Migration serveur', 'Sans objectif']);
    }

    public function test_the_board_filters_by_objective_and_remembers_it(): void
    {
        Task::create(['name' => 'Copier la base', 'objective_id' => $this->objective->id]);
        Task::create(['name' => 'Sans rapport']);

        Livewire::test(TaskBoard::class)->assertSee('Sans rapport')
            ->set('objectiveId', $this->objective->id)->assertSee('Copier la base')->assertDontSee('Sans rapport');
        $this->get(Tasks::getUrl())->assertRedirect(TaskBoard::getUrl(['objectif' => $this->objective->id]));

        $id = $this->objective->id;
        $this->objective->delete();
        Livewire::withQueryParams(['objectif' => $id])->test(TaskBoard::class)->assertSet('objectiveId', null)->assertSee('Sans rapport');
    }

    public function test_the_dashboard_card_shows_the_week_and_idle_objectives(): void
    {
        $this->travelTo('2027-01-06 10:00');
        $busy = Objective::create(['name' => 'Développement outil']);
        Objective::create(['name' => 'En pause', 'status' => 'paused']);
        $this->travelTo('2027-02-03 10:00'); // mercredi, quatre semaines plus tard
        $task = Task::create(['name' => 'Coder', 'client_id' => $this->bakery->id, 'objective_id' => $busy->id]);
        foreach ([1 => 90, 6 => 45] as $daysAgo => $minutes) { // mardi (cette semaine), jeudi dernier
            TimeEntry::create(['task_id' => $task->id, 'client_id' => $this->bakery->id, 'started_at' => now()->subDays($daysAgo), 'ended_at' => now()->subDays($daysAgo)->addMinutes($minutes), 'minutes' => $minutes]);
        }

        $this->assertSame(90, $busy->weekMinutes());
        $this->assertFalse($busy->isIdle());
        $idle = Objective::create(['name' => 'Oublié']);
        $idle->forceFill(['created_at' => now()->subDays(28)])->save();
        $this->assertTrue($idle->isIdle());

        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Objectifs en cours')->assertSee('1 h 30 cette semaine')
            ->assertSee('sans activité depuis 28 jours')->assertDontSee('En pause');
    }
}
