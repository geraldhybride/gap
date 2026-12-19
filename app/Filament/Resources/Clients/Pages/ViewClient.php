<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Support\ClientNoteForm;
use App\Models\ClientNote;
use App\Models\Task;
use App\Services\Time\TimeStats;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'un client : lien vers Hybride Manager et sites connus de HM, temps passé du mois et de l'année (part
 * facturable), tâches ouvertes par suivi, historique des notes d'intervention (0.7.8).
 */
class ViewClient extends ViewRecord
{
    use EditsTasks;

    protected static string $resource = ClientResource::class;

    protected string $view = 'filament.pages.client-view';

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->record->is_internal ? 'Client interne' : ($this->record->hm_client_id ? 'Client de Hybride Manager' : 'Client propre à GAP');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('hm')->label('Ouvrir dans Hybride Manager')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn () => $this->record->hmUrl(), shouldOpenInNewTab: true)
                ->visible(fn () => filled($this->record->hmUrl())),
            Action::make('newNote')->label('Nouvelle note')->icon(Heroicon::OutlinedPencilSquare)
                ->modalHeading('Nouvelle note : '.$this->record->name)->modalWidth('3xl')
                ->modalSubmitActionLabel('Enregistrer')
                ->schema(fn () => ClientNoteForm::components($this->record))
                ->action(function (array $data) {
                    $this->record->clientNotes()->create($data);
                    Notification::make()->title('Note enregistrée')->success()->send();
                }),
            EditAction::make()->label('Modifier')->color('gray'),
        ];
    }

    /** Modifier une note : mountAction('editNote', { note: id }). */
    public function editNoteAction(): Action
    {
        return Action::make('editNote')
            ->modalHeading('Note')->modalWidth('3xl')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema(fn () => ClientNoteForm::components($this->record))
            ->fillForm(fn (array $arguments) => ClientNoteForm::data($this->note($arguments)))
            ->action(function (array $data, array $arguments) {
                $this->note($arguments)->update($data);
                Notification::make()->title('Note enregistrée')->success()->send();
            });
    }

    /** Supprimer une note et ses documents : mountAction('deleteNote', { note: id }). */
    public function deleteNoteAction(): Action
    {
        return Action::make('deleteNote')
            ->requiresConfirmation()->color('danger')
            ->modalHeading(fn (array $arguments) => 'Supprimer la note « '.$this->note($arguments)->title.' » ?')
            ->modalDescription('La note et ses documents seront effacés définitivement.')
            ->modalSubmitActionLabel('Supprimer')
            ->action(function (array $arguments) {
                $this->note($arguments)->delete();
                Notification::make()->title('Note supprimée')->success()->send();
            });
    }

    /** Note de CE client seulement. */
    private function note(array $arguments): ClientNote
    {
        return $this->record->clientNotes()->findOrFail($arguments['note'] ?? 0);
    }

    protected function getViewData(): array
    {
        $tasks = $this->record->openTasks()->with(['client', 'type'])->withSum('timeEntries', 'minutes')
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('due_time')->get();

        return [
            'groups' => collect(TaskTrack::cases())->map(fn (TaskTrack $t) => [
                'label' => $t->getLabel(),
                'color' => $t->getColor(),
                'tasks' => $tasks->filter(fn (Task $task) => $task->track === $t)->values(),
            ])->filter(fn ($g) => $g['tasks']->isNotEmpty())->values()->all(),
            'openCount' => $tasks->count(),
            'doneCount' => $this->record->tasks()->whereNotNull('closed_at')->count(),
            'sites' => $this->record->hmClient?->sites ?? [],
            'time' => TimeStats::forClient($this->record),
            'notes' => $this->record->clientNotes()->with('tasks')->latestFirst()->get(),
        ];
    }
}
