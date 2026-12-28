<?php

namespace Tests\Feature;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Connections;
use App\Filament\Pages\TaskBoard;
use App\Filament\Pages\Tasks;
use App\Filament\Pages\TasksDone;
use App\Filament\Pages\TaskSettings;
use App\Filament\Pages\TaskWeek;
use App\Filament\Resources\ClientNotes\Pages\EditClientNote;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Clients\Pages\ManageClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Filament\Resources\TaskOptions\Pages\ManageTaskOptions;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Filament\Support\TaskForm;
use App\Livewire\QuickTask;
use App\Livewire\RunningTimer;
use App\Livewire\TaskTimeEntries;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\HmClient;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Hm\HmSettings;
use App\Services\Time\TimeTracker;
use App\Support\WeekDays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Étape 2 (0.2.0) : clients, tâches et leurs quatre vues, saisie rapide, réglages. */
class TasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_clients_and_options_are_seeded(): void
    {
        $this->assertSame(['HC', 'Nematis'], Client::query()->where('is_internal', true)->orderBy('name')->pluck('name')->all());
        $this->assertDatabaseHas('task_options', ['field' => 'type', 'label' => 'Technique']);
        $this->assertDatabaseHas('task_options', ['field' => 'action', 'label' => 'RDV']);
    }

    public function test_closing_a_task_stamps_closed_at_and_reopening_clears_it(): void
    {
        $task = Task::create(['name' => 'Essai']);
        $this->assertNull($task->closed_at);

        $task->update(['state' => TaskState::Done]);
        $this->assertNotNull($task->fresh()->closed_at);

        $task->update(['state' => TaskState::InProgress]);
        $this->assertNull($task->fresh()->closed_at);
    }

    public function test_every_task_screen_opens(): void
    {
        $this->signIn();
        $client = Client::create(['name' => 'Mairie de Test']);
        Task::create(['name' => 'Tâche visible', 'client_id' => $client->id, 'track' => TaskTrack::InProduction, 'due_on' => today()]);

        foreach (['/taches/liste', '/taches/kanban', '/taches/semaine', '/taches/terminees', '/clients', '/clients/'.$client->id,
            '/reglages/connexions', '/reglages/listes'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/taches/semaine')->assertSee('Tâche visible');
        $this->get('/clients/'.$client->id)->assertSee('Tâche visible')->assertSee('Mairie de Test');
    }

    public function test_a_task_in_progress_has_a_highlighted_card(): void
    {
        $this->signIn();
        Task::create(['name' => 'Active', 'state' => TaskState::InProgress, 'track' => TaskTrack::InProduction, 'due_on' => today()]);
        Task::create(['name' => 'Pas commencée', 'state' => TaskState::NotStarted, 'track' => TaskTrack::InProduction, 'due_on' => today()]);

        foreach (['/taches/kanban', '/taches/semaine'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/class="gt-card [^"]*gt-card-active/', $html), $url);
        }
    }

    public function test_card_names_drop_a_prefix_that_repeats_the_client(): void
    {
        $hc = Client::query()->where('name', 'HC')->first();
        $fntr = Client::create(['name' => 'FNTR 66 - Fédération Nationale']);

        $this->assertSame('mises à jour Wordpress', Task::create(['name' => 'HC > mises à jour Wordpress', 'client_id' => $hc->id])->cardName());
        $this->assertSame('changer propriétaire', Task::create(['name' => 'FNTR > changer propriétaire', 'client_id' => $fntr->id])->cardName());
        $this->assertSame('Matomo > stats', Task::create(['name' => 'Matomo > stats', 'client_id' => $hc->id])->cardName());
        $this->assertSame('HC > sans client', Task::create(['name' => 'HC > sans client'])->cardName());
    }

    public function test_the_week_folds_done_tasks_and_marks_holidays(): void
    {
        $this->signIn();
        $client = Client::create(['name' => 'Mairie de Test']);
        $friday = CarbonImmutable::parse('2026-12-25');
        Task::create(['name' => 'À faire', 'client_id' => $client->id, 'track' => TaskTrack::InProduction, 'due_on' => $friday, 'planned_minutes' => 20]);
        Task::create(['name' => 'Déjà faite', 'client_id' => $client->id, 'track' => TaskTrack::InProduction, 'due_on' => $friday, 'state' => TaskState::Done]);

        $this->get(TaskWeek::getUrl(['du' => '2026-12-21']))->assertOk()
            ->assertSeeHtml('class="gt-day-holiday">Férié</span>')
            ->assertSeeHtml('class="gt-done-fold"')
            ->assertSee('1 terminée')
            ->assertSee('⏱ 20 min')
            ->assertDontSee('0 min / 20 min');
    }

    public function test_tasks_hub_opens_the_last_chosen_view(): void
    {
        $user = $this->signIn();

        $this->get('/taches')->assertRedirect('/taches/liste');

        $this->get('/taches/kanban')->assertOk();
        $this->assertSame('kanban', $user->fresh()->preference('tasks.view'));
        $this->get('/taches')->assertRedirect('/taches/kanban');
    }

    public function test_tasks_hub_reopens_the_last_page_with_its_settings(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00'));
        $this->signIn();
        $client = Client::query()->where('name', 'HC')->first();

        Livewire::withQueryParams(['du' => '2026-12-21'])->test(TaskWeek::class)->call('shift', 1);
        $this->get('/taches')->assertRedirect('/taches/semaine?du=2026-12-28');

        Livewire::withQueryParams([])->test(TaskWeek::class)->set('from', null);
        $this->get('/taches')->assertRedirect('/taches/semaine');

        Livewire::test(TaskBoard::class)->set('clientId', $client->id);
        $this->get('/taches')->assertRedirect('/taches/kanban?client='.$client->id);

        Livewire::test(TasksDone::class)->set('days', 7);
        $this->get('/taches')->assertRedirect('/taches/terminees?jours=7');

        $this->get('/taches/liste')->assertOk();
        $this->get('/taches')->assertRedirect('/taches/liste');
    }

    public function test_list_hides_finished_tasks_by_default(): void
    {
        $this->signIn();
        $open = Task::create(['name' => 'Ouverte']);
        $done = Task::create(['name' => 'Finie', 'state' => TaskState::Done]);

        Livewire::test(ManageTasks::class)->assertCanSeeTableRecords([$open])->assertCanNotSeeTableRecords([$done]);
    }

    public function test_dragging_a_card_changes_track_or_state(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'À déplacer']);

        Livewire::test(TaskBoard::class, ['by' => 'suivi'])->call('move', $task->id, 'in_production');
        $this->assertSame(TaskTrack::InProduction, $task->fresh()->track);

        Livewire::test(TaskBoard::class, ['by' => 'etat'])->call('move', $task->id, 'urgent')->call('move', $task->id, 'n_importe_quoi');
        $this->assertSame(TaskState::Urgent, $task->fresh()->state);
    }

    public function test_board_card_edits_and_finishes_a_task(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Avant']);

        Livewire::test(TaskBoard::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->assertActionDataSet(['name' => 'Avant'])
            ->setActionData(['name' => 'Après'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('Après', $task->fresh()->name);

        Livewire::test(TaskWeek::class)->call('finishTask', $task->id);
        $this->assertSame(TaskState::Done, $task->fresh()->state);
        $this->get('/taches/terminees')->assertSee('Après');
    }

    public function test_week_view_groups_production_tasks_by_day(): void
    {
        $this->signIn();
        $monday = CarbonImmutable::today()->startOfWeek();
        Task::create(['name' => 'Mercredi', 'track' => TaskTrack::InProduction, 'due_on' => $monday->addDays(2)]);
        Task::create(['name' => 'Dimanche', 'track' => TaskTrack::InProduction, 'due_on' => $monday->addDays(6)]);
        Task::create(['name' => 'Pas en production', 'track' => TaskTrack::Waiting, 'due_on' => $monday->addDays(2)]);
        Task::create(['name' => 'Semaine prochaine', 'track' => TaskTrack::InProduction, 'due_on' => $monday->addWeek()]);

        Livewire::test(TaskWeek::class)->assertSee('Mercredi')->assertSee('Dimanche')->assertDontSee('Pas en production')->assertDontSee('Semaine prochaine')
            ->call('shift', 1)->assertSee('Semaine prochaine');
    }

    public function test_week_day_cards_show_the_time_but_not_the_date(): void
    {
        $this->signIn();
        $day = CarbonImmutable::today()->startOfWeek()->addDays(3);
        $task = Task::create(['name' => 'Appel client', 'track' => TaskTrack::InProduction, 'due_on' => $day, 'due_time' => '14:30']);

        Livewire::test(TaskWeek::class)
            ->assertSeeHtml('<span class="gt-card-due">14 h 30</span>')
            ->assertDontSeeHtml('<span class="gt-card-due">'.e($task->dueLabel()).'</span>');
    }

    public function test_week_shows_working_days_unless_weekend_is_added(): void
    {
        $this->signIn();
        $monday = CarbonImmutable::parse('2026-12-21');

        Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])
            ->assertSee('vendredi 25/12')->assertDontSee('samedi 26/12')->assertDontSee('dimanche 27/12')
            ->assertSee('21 – 25 décembre 2026')->assertSee('Semaine 52')
            ->call('shift', 1)->assertSee('28 décembre 2026 – 1er janvier 2027');

        Task::create(['name' => 'Tâche du dimanche', 'track' => TaskTrack::InProduction, 'due_on' => $monday->addDays(6)]);
        Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])->assertSee('dimanche 27/12')->assertDontSee('samedi 26/12');

        Livewire::test(TaskSettings::class)->call('toggleWeekendDay', 'saturday');
        $this->assertSame(['saturday'], WeekDays::weekend());
        Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])->assertSee('samedi 26/12')->assertSee('21 – 27 décembre 2026');
        Task::query()->delete();
        Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])->assertSee('21 – 26 décembre 2026')->assertDontSee('dimanche 27/12');
        $this->get('/reglages/taches')->assertOk()->assertSee('Samedi');
    }

    public function test_task_to_plan_is_dragged_onto_a_day_and_back(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Devis à préparer', 'track' => TaskTrack::ToPlan]);
        $wednesday = CarbonImmutable::today()->startOfWeek()->addDays(2);

        $page = Livewire::test(TaskWeek::class)->assertSee('À planifier')->assertSee('Devis à préparer');

        $page->call('moveTo', $task->id, $wednesday->toDateString());
        $task->refresh();
        $this->assertSame(TaskTrack::InProduction, $task->track);
        $this->assertSame($wednesday->toDateString(), $task->due_on->toDateString());

        $page->call('moveTo', $task->id, 'plan');
        $task->refresh();
        $this->assertSame(TaskTrack::ToPlan, $task->track);
        $this->assertNull($task->due_on);

        $page->call('moveTo', $task->id, 'pas-une-date');
        $this->assertSame(TaskTrack::ToPlan, $task->fresh()->track);
    }

    public function test_kanban_cards_are_ordered_by_drag_and_drop(): void
    {
        $this->signIn();
        $a = Task::create(['name' => 'Carte A', 'track' => TaskTrack::Inbox, 'due_on' => '2026-12-01']);
        $b = Task::create(['name' => 'Carte B', 'track' => TaskTrack::Inbox, 'due_on' => '2026-12-02']);
        $c = Task::create(['name' => 'Carte C', 'track' => TaskTrack::Inbox, 'due_on' => '2026-12-03']);
        $d = Task::create(['name' => 'Carte D', 'track' => TaskTrack::ToPlan]);

        $page = Livewire::test(TaskBoard::class, ['by' => 'suivi'])->assertSeeInOrder(['Carte A', 'Carte B', 'Carte C']);

        // C remonte en tête de sa colonne.
        $page->call('move', $c->id, 'inbox', [$c->id, $a->id, $b->id])->assertSeeInOrder(['Carte C', 'Carte A', 'Carte B']);
        $this->assertSame(1, $c->fresh()->board_order_track);

        // D arrive de « À planifier » entre A et B ; une carte d'une autre colonne glissée dans la liste est ignorée.
        $page->call('move', $d->id, 'inbox', [$c->id, $a->id, $d->id, 999, $b->id])->assertSeeInOrder(['Carte C', 'Carte A', 'Carte D', 'Carte B']);
        $this->assertSame(TaskTrack::Inbox, $d->fresh()->track);
        $this->assertSame([1, 2, 3, 4], [$c->fresh()->board_order_track, $a->fresh()->board_order_track, $d->fresh()->board_order_track, $b->fresh()->board_order_track]);

        // Changée de colonne par la fiche : perd son rang ; l'ordre Par état est indépendant.
        $a->update(['track' => TaskTrack::ToPlan]);
        $this->assertNull($a->fresh()->board_order_track);
        $this->assertNull($c->fresh()->board_order_state);
    }

    public function test_week_cards_are_ordered_within_a_day_and_copies_land_in_place(): void
    {
        $this->signIn();
        $wednesday = CarbonImmutable::today()->startOfWeek()->addDays(2)->toDateString();
        $a = Task::create(['name' => 'Jour A', 'track' => TaskTrack::InProduction, 'due_on' => $wednesday, 'due_time' => '09:00:00']);
        $b = Task::create(['name' => 'Jour B', 'track' => TaskTrack::InProduction, 'due_on' => $wednesday, 'due_time' => '10:00:00']);
        $c = Task::create(['name' => 'Jour C', 'track' => TaskTrack::InProduction, 'due_on' => $wednesday, 'due_time' => '11:00:00']);
        $p = Task::create(['name' => 'Plan P', 'track' => TaskTrack::ToPlan]);

        $page = Livewire::test(TaskWeek::class)->assertSeeInOrder(['Jour A', 'Jour B', 'Jour C']);

        // C remonte en tête du mercredi, P arrive entre A et B.
        $page->call('moveTo', $c->id, $wednesday, [$c->id, $a->id, $b->id])->assertSeeInOrder(['Jour C', 'Jour A', 'Jour B']);
        $page->call('moveTo', $p->id, $wednesday, [$c->id, $a->id, $p->id, $b->id])->assertSeeInOrder(['Jour C', 'Jour A', 'Plan P', 'Jour B']);
        $this->assertSame(3, $p->fresh()->week_order);

        // Copie (Ctrl) de B en tête : 0 marque sa place, B garde la sienne.
        $page->call('copyTo', $b->id, $wednesday, [0, $c->id, $a->id, $p->id, $b->id]);
        $copy = Task::where('name', 'Jour B')->where('id', '!=', $b->id)->sole();
        $this->assertSame(1, $copy->week_order);
        $this->assertSame(5, $b->fresh()->week_order);

        // Échéance changée par la fiche : le rang est perdu.
        $a->update(['due_on' => CarbonImmutable::parse($wednesday)->addDay()->toDateString()]);
        $this->assertNull($a->fresh()->week_order);
    }

    public function test_a_task_sheet_lists_edits_and_deletes_its_time_entries(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Refonte', 'track' => TaskTrack::Inbox]);
        $other = Task::create(['name' => 'Autre', 'track' => TaskTrack::Inbox]);
        $tracker = app(TimeTracker::class);
        $first = $tracker->log($task, null, CarbonImmutable::today(), 30, note: 'Maquette');
        $second = $tracker->log($task, null, CarbonImmutable::today()->subDay(), 45);
        $foreign = $tracker->log($other, null, CarbonImmutable::today(), 20);

        // La fiche de la tâche montre la section.
        Livewire::test(TaskBoard::class)->mountAction('editTask', ['task' => $task->id])->assertMountedActionModalSee('Saisies de temps');

        $list = Livewire::test(TaskTimeEntries::class, ['taskId' => $task->id])
            ->assertCanSeeTableRecords([$first, $second])->assertCanNotSeeTableRecords([$foreign])
            ->assertSee('Maquette')->assertSee('1 h 15');

        $list->callTableAction('edit', $first, ['started_at' => $first->started_at->format('Y-m-d H:i:s'), 'duration' => '1h', 'billable' => false, 'note' => 'Maquette v2'])
            ->assertHasNoTableActionErrors()->assertDispatched('gap-task-saved');
        $first->refresh();
        $this->assertSame(60, $first->minutes);
        $this->assertSame('Maquette v2', $first->note);
        $this->assertFalse($first->billable);

        $list->callTableAction('delete', $second)->assertDispatched('gap-task-saved');
        $this->assertNull(TimeEntry::find($second->id));

        $list->callTableAction('add', data: ['day' => CarbonImmutable::today()->toDateString(), 'duration' => '15', 'billable' => true]);
        $this->assertSame(75, (int) $task->timeEntries()->sum('minutes'));
        $this->assertSame(20, $foreign->fresh()->minutes);
    }

    public function test_a_card_shows_its_open_timer_with_pause_and_stop(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Maquette', 'track' => TaskTrack::Inbox]);

        $page = Livewire::test(TaskBoard::class, ['by' => 'suivi'])->assertSee('Démarrer le chrono sur « Maquette »')->assertDontSee('class="gt-card-chrono"', false);
        $page->call('startTimer', $task->id)->assertSee('class="gt-card-chrono"', false)->assertSee('Mettre en pause le chrono de « Maquette »')
            ->assertSee('Arrêter le chrono de « Maquette »')->assertDontSee('Démarrer le chrono sur « Maquette »');

        $page->call('toggleTimer', $task->id)->assertSee('En pause')->assertSee('Reprendre le chrono de « Maquette »');
        $this->assertTrue($task->openTimer()->first()->isPaused());
        $page->call('toggleTimer', $task->id);
        $this->assertFalse($task->openTimer()->first()->isPaused());

        // ⏹ : événement vers la barre du haut, qui arrête le chrono.
        $entry = $task->openTimer()->first();
        Livewire::test(RunningTimer::class)->dispatch('gap-timer-stop', entry: $entry->id);
        $this->assertNotNull($entry->fresh()->ended_at);
        Livewire::test(TaskBoard::class, ['by' => 'suivi'])->assertDontSee('class="gt-card-chrono"', false)->assertSee('Démarrer le chrono sur « Maquette »');
    }

    public function test_a_task_card_is_duplicated_without_its_time(): void
    {
        $this->signIn();
        $client = Client::create(['name' => 'Canet']);
        $note = ClientNote::create(['client_id' => $client->id, 'title' => 'Réunion', 'body' => '<p>x</p>', 'occurred_on' => CarbonImmutable::today()]);
        $wednesday = CarbonImmutable::today()->startOfWeek()->addDays(2);
        $task = Task::create(['name' => 'Rapport mensuel', 'client_id' => $client->id, 'track' => TaskTrack::InProduction,
            'state' => TaskState::InProgress, 'due_on' => $wednesday->toDateString(), 'due_time' => '09:30:00', 'planned_minutes' => 45, 'note_ids' => [$note->id]]);
        app(TimeTracker::class)->log($task, null, CarbonImmutable::today(), 30);

        $page = Livewire::test(TaskWeek::class)->assertSee('Dupliquer « Rapport mensuel »');
        $page->call('duplicateTask', $task->id);

        $copy = Task::where('id', '!=', $task->id)->sole();
        $this->assertSame('Rapport mensuel', $copy->name);
        $this->assertSame($client->id, $copy->client_id);
        $this->assertSame(TaskState::NotStarted, $copy->state);
        $this->assertSame(TaskTrack::InProduction, $copy->track);
        $this->assertSame($wednesday->toDateString(), $copy->due_on->toDateString());
        $this->assertSame(45, $copy->planned_minutes);
        $this->assertSame([$note->id], $copy->notes()->pluck('client_notes.id')->all());
        $this->assertSame(0, $copy->touchMinutes());
        $this->assertNull($copy->closed_at);

        // Ctrl + glisser : copie sur un autre jour, l'original reste.
        $friday = $wednesday->addDays(2);
        $page->call('copyTo', $task->id, $friday->toDateString());
        $this->assertSame(3, Task::count());
        $this->assertSame($wednesday->toDateString(), $task->fresh()->due_on->toDateString());
        $this->assertTrue(Task::whereDate('due_on', $friday)->exists());

        $page->call('copyTo', $task->id, 'pas-une-date');
        $this->assertSame(3, Task::count());
    }

    public function test_a_task_card_is_deleted_after_confirmation_and_its_time_stays(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'À jeter', 'track' => TaskTrack::ToPlan]);
        $entry = app(TimeTracker::class)->log($task, null, CarbonImmutable::today(), 30);

        Livewire::test(TaskWeek::class)->assertSee('Supprimer « À jeter »')
            ->mountAction('deleteTask', ['task' => $task->id])
            ->assertActionMounted('deleteTask')
            ->callMountedAction();

        $this->assertNull(Task::find($task->id));
        $this->assertNull($entry->fresh()->task_id);
        Livewire::test(TaskBoard::class)->assertDontSee('À jeter');
    }

    public function test_planned_and_logged_time_on_cards_and_days(): void
    {
        $this->signIn();
        $monday = CarbonImmutable::parse('2026-12-21');
        $a = Task::create(['name' => 'Maquette', 'track' => TaskTrack::InProduction, 'due_on' => $monday, 'planned_minutes' => 90]);
        Task::create(['name' => 'Appel', 'track' => TaskTrack::InProduction, 'due_on' => $monday, 'planned_minutes' => 30]);
        $tracker = app(TimeTracker::class);
        $tracker->log($a, null, $monday, 45);
        $tracker->log($a, null, $monday->addDay(), 60);

        Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])
            ->assertSee('1 h 45 / 1 h 30')            // carte : réalisé / prévu (dépassé)
            ->assertSee('Prévu')->assertSee('2 h 00')  // lundi : 1 h 30 + 30 min
            ->assertSee('45 min');                     // lundi : saisi ce jour-là

        Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])
            ->mountAction('editTask', ['task' => $a->id])
            ->assertActionDataSet(['planned_minutes' => '1 h 30'])
            ->setActionData(['planned_minutes' => '2h15'])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(135, $a->fresh()->planned_minutes);

        Livewire::test(TaskWeek::class)->mountAction('editTask', ['task' => $a->id])
            ->setActionData(['planned_minutes' => 'beaucoup'])->callMountedAction()->assertHasActionErrors(['planned_minutes']);
    }

    public function test_week_shows_the_logged_time_outside_the_tasks_of_the_day(): void
    {
        $this->signIn();
        $monday = CarbonImmutable::parse('2026-12-14');
        $planned = Task::create(['name' => 'Maquette', 'track' => TaskTrack::InProduction, 'due_on' => $monday, 'planned_minutes' => 300]);
        $done = Task::create(['name' => 'Livrée', 'track' => TaskTrack::InProduction, 'due_on' => $monday, 'state' => TaskState::Done]);
        $other = Task::create(['name' => 'Imprévu', 'track' => TaskTrack::InProduction, 'due_on' => $monday->addDays(3)]);
        $client = Client::query()->where('name', 'HC')->first();
        $tracker = app(TimeTracker::class);
        $tracker->log($planned, null, $monday, 200);
        $tracker->log($done, null, $monday, 40);
        $tracker->log($other, null, $monday, 75);                 // tâche d'un autre jour
        $tracker->log(null, $client, $monday, 45);                // sans tâche
        $tracker->log($planned, null, $monday->addDay(), 25);     // mardi : rien de prévu
        $tracker->log($other, null, $monday->addDays(3), 50);     // jeudi : tout sur la tâche du jour

        $page = Livewire::test(TaskWeek::class, ['from' => $monday->toDateString()])
            ->assertSee('dont 2 h 00 hors prévu');
        $days = collect($page->viewData('days'))->keyBy('date');
        $this->assertSame([360, 120], [$days['2026-12-14']['logged'], $days['2026-12-14']['loggedOutside']]);
        $this->assertSame([25, 25], [$days['2026-12-15']['logged'], $days['2026-12-15']['loggedOutside']]);
        $this->assertSame([0, 0], [$days['2026-12-16']['logged'], $days['2026-12-16']['loggedOutside']]);
        $this->assertSame([50, 0], [$days['2026-12-17']['logged'], $days['2026-12-17']['loggedOutside']]);
        $this->assertStringContainsString('Saisi 25 min, hors prévu', preg_replace('/\s+/', ' ', strip_tags($page->html())));
        $page->assertDontSee('dont 25 min')->assertDontSee('dont 50 min');
    }

    public function test_a_task_is_linked_to_several_notes_and_a_note_to_several_tasks(): void
    {
        $this->signIn();
        $client = Client::query()->where('name', 'HC')->first();
        $task = Task::create(['name' => 'Refonte', 'client_id' => $client->id]);
        $other = Task::create(['name' => 'Migration', 'client_id' => $client->id]);
        $n1 = ClientNote::create(['client_id' => $client->id, 'occurred_on' => '2026-12-10', 'title' => 'Réunion de lancement', 'body' => '<p>Ok</p>']);
        $n2 = ClientNote::create(['client_id' => $client->id, 'occurred_on' => '2026-12-12', 'title' => 'Appel', 'body' => '<p>Ok</p>']);

        Livewire::test(TaskWeek::class)
            ->mountAction('editTask', ['task' => $task->id])
            ->assertActionDataSet(['note_ids' => []])
            ->setActionData(['note_ids' => [$n1->id, $n2->id]])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertEqualsCanonicalizing([$n1->id, $n2->id], $task->notes()->pluck('client_notes.id')->all());

        $this->assertStringStartsWith('Temps réalisé : 0 min · Lead time', TaskForm::spentLine($task->id));

        // Depuis la note : une seconde tâche, la première gardée.
        $n1->update(['task_ids' => [$task->id, $other->id]]);
        $this->assertEqualsCanonicalizing([$task->id, $other->id], $n1->tasks()->pluck('tasks.id')->all());
        $this->assertEqualsCanonicalizing([$task->id, $other->id],
            Livewire::test(EditClientNote::class, ['record' => $n1->id])->get('data.task_ids'));

        Livewire::test(TaskWeek::class)->mountAction('editTask', ['task' => $task->id])
            ->setActionData(['note_ids' => [$n2->id]])->callMountedAction();
        $this->assertSame([$n2->id], $task->notes()->pluck('client_notes.id')->all());
        $this->assertSame([$other->id], $n1->tasks()->pluck('tasks.id')->all());

        $this->get('/notes')->assertOk();
        $this->get('/clients/'.$client->id)->assertSee('« Migration »', false);
        $task->delete();
        $this->assertSame(0, DB::table('client_note_task')->where('task_id', $task->id)->count());
    }

    public function test_quick_task_creates_a_task_in_the_inbox(): void
    {
        $this->signIn();
        $client = Client::query()->where('name', 'HC')->first();

        Livewire::test(QuickTask::class)->call('open')->assertActionMounted('quickTask');

        Livewire::test(QuickTask::class)
            ->callAction('quickTask', ['name' => 'Rappeler le client', 'client_id' => $client->id])
            ->assertDispatched('gap-task-saved');

        $task = Task::query()->where('name', 'Rappeler le client')->firstOrFail();
        $this->assertSame(TaskTrack::Inbox, $task->track);
        $this->assertSame($client->id, $task->client_id);
    }

    public function test_quick_task_button_and_key_are_on_every_screen(): void
    {
        $this->signIn();

        $this->get('/')->assertSee("Livewire.dispatch('gap-quick-task')", false)->assertSee('Nouvelle tâche (touche N)');
    }

    public function test_client_can_be_linked_to_hybride_manager(): void
    {
        $this->signIn();
        HmClient::create(['id' => 42, 'name' => 'Boitaclous', 'url' => 'https://hybride.app/admin/clients/42', 'sites' => [['nom' => 'boitaclous.com', 'adresse' => 'https://boitaclous.com', 'statut' => 'active']]]);

        Livewire::test(ManageClients::class)
            ->callAction('create', ['hm_client_id' => 42, 'name' => 'Boitaclous', 'is_internal' => false])
            ->assertHasNoActionErrors();

        $client = Client::query()->where('hm_client_id', 42)->firstOrFail();
        $this->assertSame('https://hybride.app/admin/clients/42', $client->hmUrl());
        Livewire::test(ViewClient::class, ['record' => $client->id])->assertSee('boitaclous.com');
        $this->assertStringContainsString('/clients/'.$client->id, ClientResource::getUrl('view', ['record' => $client]));
    }

    public function test_option_lists_can_grow(): void
    {
        $this->signIn();

        Livewire::test(ManageTaskOptions::class)
            ->callAction('create', ['field' => 'type', 'label' => 'Hébergement'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('task_options', ['field' => 'type', 'label' => 'Hébergement']);
    }

    public function test_connections_page_never_shows_the_key(): void
    {
        $this->signIn();

        Livewire::test(Connections::class)
            ->callAction('hmSettings', ['url' => 'https://hybride.app', 'key' => 'hmgap_secret_de_test'])
            ->assertHasNoActionErrors();

        $this->assertSame('hmgap_secret_de_test', HmSettings::apiKey());
        $this->get('/reglages/connexions')->assertOk()->assertSee('enregistrée (chiffrée)')->assertDontSee('hmgap_secret_de_test');
        $this->assertDatabaseMissing('app_settings', ['value' => json_encode('hmgap_secret_de_test')]);
    }

    public function test_tasks_done_lists_recently_closed_tasks_with_lead_time(): void
    {
        $this->signIn();
        $task = Task::create(['name' => 'Vieille tâche']);
        $task->created_at = now()->subDays(3);
        $task->save();
        $task->update(['state' => TaskState::Done]);

        $this->assertSame('3 j', TasksDone::leadTime($task->fresh()));
        $this->get('/taches/terminees')->assertSee('Vieille tâche')->assertSee('Lead time : 3 j');
    }

    public function test_tasks_view_urls(): void
    {
        $this->assertStringEndsWith('/taches/semaine', Tasks::viewUrl('semaine'));
        $this->assertStringEndsWith('/taches/liste', Tasks::viewUrl('inconnue'));
    }
}
