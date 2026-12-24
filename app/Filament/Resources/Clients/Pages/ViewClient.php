<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\DeletesNotes;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Task;
use App\Services\Time\TimeStats;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fiche d'un client : lien vers Hybride Manager et sites connus de HM, temps passé du mois et de l'année (part
 * facturable), tâches ouvertes par suivi, historique des notes d'intervention (0.7.8).
 */
class ViewClient extends ViewRecord
{
    use DeletesNotes;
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
            // 0.13.1 : ouvre la fenêtre « Nouveau projet » de la rubrique Projets, le client déjà choisi.
            Action::make('newProject')->label('Nouveau projet')->icon(Heroicon::OutlinedFolderPlus)->color('gray')
                ->url(fn () => ProjectResource::getUrl('index', ['action' => 'create', 'actionArguments' => ['client' => $this->record->id]])),
            // 0.9.0 : une note s'écrit sur sa propre page, le client déjà choisi.
            Action::make('newNote')->label('Nouvelle note')->icon(Heroicon::OutlinedPencilSquare)
                ->url(fn () => ClientNoteResource::getUrl('create', ['client' => $this->record->id])),
            EditAction::make()->label('Modifier')->color('gray'),
        ];
    }

    /** Notes que cette page peut supprimer : celles de CE client seulement. */
    protected function notesQuery(): HasMany
    {
        return $this->record->clientNotes();
    }

    protected function getViewData(): array
    {
        $tasks = $this->record->openTasks()->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes')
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
            // 0.13.1 : ouverts d'abord, puis par fin prévue.
            'projects' => $this->record->projects()->withProgress()->orderByRaw("status = 'done'")->orderByRaw('ends_on IS NULL')->orderBy('ends_on')->orderBy('name')->get(),
            'notes' => $this->record->clientNotes()->with('tasks')->latestFirst()->get(),
        ];
    }
}
