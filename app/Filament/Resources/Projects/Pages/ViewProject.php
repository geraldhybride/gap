<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Enums\ProjectStatus;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\DeletesNotes;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Filament\Pages\Concerns\ManagesProjectDocuments;
use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Support\TaskForm;
use App\Models\ClientNote;
use App\Models\Task;
use App\Services\Commitments\CommitmentPlanner;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;

/**
 * Page d'un projet (0.13.0) : avancement, temps passé / prévu, engagements, tâches ouvertes puis terminées (repliées),
 * liens et documents (0.14.0), notes. On y crée une tâche ou une note déjà rattachée, on y rattache ou en retire l'existant.
 */
class ViewProject extends ViewRecord
{
    use DeletesNotes;
    use EditsTasks;
    use ManagesProjectDocuments;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.pages.project-view';

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $project = $this->record;
        $dates = collect([
            $project->starts_on ? 'début le '.$project->starts_on->format('d/m/Y') : null,
            $project->ends_on ? 'fin prévue le '.$project->ends_on->format('d/m/Y').($project->isLate() ? ' (dépassée)' : '') : null,
            $project->hmOrder ? 'BC '.$project->hmOrder->shortLabel() : null,
        ])->filter()->map(fn (string $text) => ' · '.e($text))->implode('');

        return new HtmlString('<a href="'.e(ClientResource::getUrl('view', ['record' => $project->client_id])).'" style="text-decoration: underline">'
            .e($project->client->name).'</a> · '.e($project->status->getLabel()).$dates
            .($project->objective ? ' · objectif : <a href="'.e(ObjectiveResource::getUrl('view', ['record' => $project->objective_id])).'" style="text-decoration: underline">'
                .e($project->objective->name).'</a>' : ''));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newTask')->label('Nouvelle tâche')->icon(Heroicon::OutlinedPlus)
                ->model(Task::class)
                ->modalHeading('Nouvelle tâche du projet')->modalWidth('3xl')->modalSubmitActionLabel('Créer')
                ->schema(TaskForm::components())
                ->fillForm(fn () => [
                    'client_id' => $this->record->client_id,
                    'project_id' => $this->record->id,
                    'hm_order_id' => $this->record->hm_order_id,
                    'track' => TaskTrack::Inbox->value,
                    'state' => TaskState::NotStarted->value,
                ])
                ->action(function (array $data) {
                    $task = Task::create($data);
                    Notification::make()->title('Tâche créée : '.$task->name)->success()->send();
                }),
            Action::make('newNote')->label('Nouvelle note')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->url(fn () => ClientNoteResource::getUrl('create', ['projet' => $this->record->id])),
            Action::make('attach')->label('Rattacher')->icon(Heroicon::OutlinedLink)->color('gray')
                ->modalHeading('Rattacher au projet')->modalWidth('2xl')->modalSubmitActionLabel('Rattacher')
                ->modalDescription('Tâches et notes du client qui ne sont dans aucun projet.')
                ->schema([
                    Select::make('tasks')->label('Tâches')->multiple()->searchable()->placeholder('Aucune')
                        ->options(fn () => $this->freeTasks()),
                    Select::make('notes')->label('Notes')->multiple()->searchable()->placeholder('Aucune')
                        ->options(fn () => $this->freeNotes()),
                ])
                ->action(fn (array $data) => $this->attachItems($data)),
            ActionGroup::make([
                EditAction::make()->label('Modifier'),
                Action::make('finish')->label('Terminer le projet')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn () => $this->record->status->isOpen())
                    ->requiresConfirmation()
                    ->modalDescription(fn () => $this->record->openTasksWarning() ?? 'Toutes ses tâches sont terminées.')
                    ->modalSubmitActionLabel('Terminer')
                    ->action(function () {
                        $this->record->update(['status' => ProjectStatus::Done]);
                        Notification::make()->title('Projet terminé')->success()->send();
                    }),
                Action::make('reopen')->label('Rouvrir le projet')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn () => ! $this->record->status->isOpen())
                    ->action(fn () => $this->record->update(['status' => ProjectStatus::Active])),
                DeleteAction::make()->label('Supprimer')->modalDescription(ProjectResource::DELETE_WARNING),
            ])->icon(Heroicon::OutlinedEllipsisVertical)->color('gray')->label('Autres actions'),
        ];
    }

    /** @return array<int, string> tâches du client sans projet : les ouvertes d'abord, puis les dernières terminées. */
    private function freeTasks(): array
    {
        $free = fn () => Task::query()->where('client_id', $this->record->client_id)->whereNull('project_id');

        return $free()->open()->orderBy('name')->get()
            ->concat($free()->whereNotIn('state', TaskState::open())->latest('closed_at')->limit(200)->get())
            ->mapWithKeys(fn (Task $t) => [$t->id => $t->name.($t->state->isOpen() ? '' : ' (terminée)')])->all();
    }

    /** @return array<int, string> notes du client sans projet, la plus récente d'abord. */
    private function freeNotes(): array
    {
        return ClientNote::query()->where('client_id', $this->record->client_id)->whereNull('project_id')->latestFirst()->get()
            ->mapWithKeys(fn (ClientNote $n) => [$n->id => $n->occurred_on->format('d/m/Y').' · '.$n->title])->all();
    }

    /** Une par une : le modèle vérifie que le projet est bien celui du client. */
    private function attachItems(array $data): void
    {
        $count = 0;
        foreach ([[Task::class, $data['tasks'] ?? []], [ClientNote::class, $data['notes'] ?? []]] as [$model, $ids]) {
            foreach ($model::query()->where('client_id', $this->record->client_id)->whereNull('project_id')->whereKey($ids)->get() as $item) {
                $item->update(['project_id' => $this->record->id]);
                $count++;
            }
        }
        Notification::make()->title(match ($count) {
            0 => 'Rien à rattacher', 1 => '1 élément rattaché', default => $count.' éléments rattachés',
        })->success()->send();
    }

    /** Retire une tâche du projet, sans la supprimer. */
    public function detachTask(int $task): void
    {
        $this->record->tasks()->findOrFail($task)->update(['project_id' => null]);
        Notification::make()->title('Tâche retirée du projet')->success()->send();
    }

    /** Retire une note du projet, sans la supprimer. */
    public function detachNote(int $note): void
    {
        $this->record->notes()->findOrFail($note)->update(['project_id' => null]);
        Notification::make()->title('Note retirée du projet')->success()->send();
    }

    /** Notes que cette page peut supprimer : celles du projet seulement. */
    protected function notesQuery(): HasMany
    {
        return $this->record->notes();
    }

    protected function getViewData(): array
    {
        $tasks = $this->record->tasks()->with(['client', 'type', 'openTimer', 'hmOrder', 'notes:id,title'])->withSum('timeEntries', 'minutes')
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('due_time')->orderBy('id')->get();
        [$open, $done] = $tasks->partition(fn (Task $task) => $task->state->isOpen());

        return [
            'open' => $open->values(),
            'done' => $done->sortByDesc('closed_at')->values(),
            'percent' => $tasks->isEmpty() ? null : (int) round(100 * $done->count() / $tasks->count()),
            'spent' => (int) $tasks->sum('time_entries_sum_minutes'),
            'planned' => (int) $tasks->sum('planned_minutes'),
            'commitments' => CommitmentPlanner::current()->sorted()
                ->filter(fn (array $item) => $item['task']->project_id === $this->record->id)
                ->sortBy(fn (array $item) => $item['task']->promised_on->toDateString())->values(),
            'documents' => $this->record->documents()->get(),
            'notes' => $this->record->notes()->with('tasks')->latestFirst()->get(),
        ];
    }
}
