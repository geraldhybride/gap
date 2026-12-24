<?php

namespace App\Filament\Resources\Objectives\Pages;

use App\Enums\ObjectiveStatus;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Filament\Support\TaskForm;
use App\Models\Project;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Page d'un objectif (0.16.0) : avancement, temps passé / prévu, projets liés, tâches ouvertes par client (celles des
 * projets et celles rattachées directement), terminées repliées. On y crée une tâche, on y rattache ou en retire l'existant.
 */
class ViewObjective extends ViewRecord
{
    use EditsTasks;

    protected static string $resource = ObjectiveResource::class;

    protected string $view = 'filament.pages.objective-view';

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $objective = $this->record;

        return $objective->status->getLabel()
            .($objective->target_on ? ' · date visée le '.$objective->target_on->format('d/m/Y').($objective->isLate() ? ' (dépassée)' : '') : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newTask')->label('Nouvelle tâche')->icon(Heroicon::OutlinedPlus)
                ->model(Task::class)
                ->modalHeading('Nouvelle tâche de l\'objectif')->modalWidth('3xl')->modalSubmitActionLabel('Créer')
                ->schema(TaskForm::components())
                ->fillForm(fn () => [
                    'objective_id' => $this->record->id,
                    'track' => TaskTrack::Inbox->value,
                    'state' => TaskState::NotStarted->value,
                ])
                ->action(function (array $data) {
                    $task = Task::create($data);
                    Notification::make()->title('Tâche créée : '.$task->name)->success()->send();
                }),
            Action::make('attach')->label('Rattacher')->icon(Heroicon::OutlinedLink)->color('gray')
                ->modalHeading('Rattacher à l\'objectif')->modalWidth('2xl')->modalSubmitActionLabel('Rattacher')
                ->modalDescription('Projets et tâches de tous les clients qui n\'ont pas encore d\'objectif. Un projet apporte toutes ses tâches.')
                ->schema([
                    Select::make('projects')->label('Projets')->multiple()->searchable()->placeholder('Aucun')
                        ->options(fn () => $this->freeProjects()->with('client')->orderBy('name')->get()
                            ->mapWithKeys(fn (Project $p) => [$p->id => $p->name.' · '.$p->client->name.($p->status->isOpen() ? '' : ' (terminé)')])->all()),
                    Select::make('tasks')->label('Tâches')->multiple()->searchable()->placeholder('Aucune')
                        ->options(fn () => $this->freeTaskChoices()),
                ])
                ->action(fn (array $data) => $this->attachItems($data)),
            ActionGroup::make([
                EditAction::make()->label('Modifier'),
                Action::make('achieve')->label('Objectif atteint')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn () => $this->record->status->isOpen())
                    ->requiresConfirmation()
                    ->modalDescription(fn () => $this->record->openTasksWarning() ?? 'Aucune tâche n\'est encore ouverte.')
                    ->modalSubmitActionLabel('Objectif atteint')
                    ->action(function () {
                        $this->record->update(['status' => ObjectiveStatus::Achieved]);
                        Notification::make()->title('Objectif atteint')->success()->send();
                    }),
                Action::make('reopen')->label('Rouvrir l\'objectif')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn () => ! $this->record->status->isOpen())
                    ->action(fn () => $this->record->update(['status' => ObjectiveStatus::Active])),
                DeleteAction::make()->label('Supprimer')->modalDescription(ObjectiveResource::DELETE_WARNING),
            ])->icon(Heroicon::OutlinedEllipsisVertical)->color('gray')->label('Autres actions'),
        ];
    }

    private function freeProjects(): Builder
    {
        return Project::query()->whereNull('objective_id');
    }

    /** Tâches sans objectif, ni le leur ni celui de leur projet. */
    private function freeTasks(): Builder
    {
        return Task::query()->whereNull('objective_id')->whereDoesntHave('project', fn (Builder $q) => $q->whereNotNull('objective_id'));
    }

    /** @return array<int, string> les ouvertes d'abord, puis les dernières terminées. */
    private function freeTaskChoices(): array
    {
        return $this->freeTasks()->with('client')->open()->orderBy('name')->get()
            ->concat($this->freeTasks()->with('client')->whereNotIn('state', TaskState::open())->latest('closed_at')->limit(200)->get())
            ->mapWithKeys(fn (Task $t) => [$t->id => $t->name.($t->client ? ' · '.$t->client->name : '').($t->state->isOpen() ? '' : ' (terminée)')])->all();
    }

    private function attachItems(array $data): void
    {
        $projects = $this->freeProjects()->whereKey($data['projects'] ?? [])->get();
        $tasks = $this->freeTasks()->whereKey($data['tasks'] ?? [])->get();
        foreach ($projects->concat($tasks) as $item) {
            $item->update(['objective_id' => $this->record->id]);
        }
        $count = $projects->count() + $tasks->count();
        Notification::make()->title(match ($count) {
            0 => 'Rien à rattacher', 1 => '1 élément rattaché', default => $count.' éléments rattachés',
        })->success()->send();
    }

    /** Retire une tâche rattachée directement (celles d'un projet suivent leur projet), sans la supprimer. */
    public function detachTask(int $task): void
    {
        Task::query()->where('objective_id', $this->record->id)->findOrFail($task)->update(['objective_id' => null]);
        Notification::make()->title('Tâche retirée de l\'objectif')->success()->send();
    }

    /** Retire un projet, donc ses tâches, sans rien supprimer. */
    public function detachProject(int $project): void
    {
        $this->record->projects()->findOrFail($project)->update(['objective_id' => null]);
        Notification::make()->title('Projet retiré de l\'objectif')->success()->send();
    }

    protected function getViewData(): array
    {
        $tasks = $this->record->allTasks()->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes')
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('due_time')->orderBy('id')->get();
        [$open, $done] = $tasks->partition(fn (Task $task) => $task->state->isOpen());

        return [
            'openCount' => $open->count(),
            'groups' => $open->groupBy(fn (Task $task) => $task->client?->name ?? 'Sans client')->sortKeys(SORT_NATURAL | SORT_FLAG_CASE),
            'done' => $done->sortByDesc('closed_at')->values(),
            'total' => $tasks->count(),
            'percent' => $tasks->isEmpty() ? null : (int) round(100 * $done->count() / $tasks->count()),
            'spent' => (int) $tasks->sum('time_entries_sum_minutes'),
            'planned' => (int) $tasks->sum('planned_minutes'),
            'projects' => $this->record->projects()->with('client')->withProgress()->orderBy('name')->get(),
        ];
    }
}
