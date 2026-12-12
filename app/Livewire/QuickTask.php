<?php

namespace App\Livewire;

use App\Enums\TaskTrack;
use App\Filament\Support\TaskForm;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Saisie rapide d'une tâche depuis n'importe quel écran : touche N (hors d'un champ) ou bouton « + » de la barre du
 * haut, qui envoient l'événement navigateur « gap-quick-task ». Fenêtre courte (nom, client, suivi, échéance) ;
 * « Créer et en ajouter une autre » garde la fenêtre ouverte. Placé en fin de page (render hook BODY_END).
 */
class QuickTask extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[On('gap-quick-task')]
    public function open(): void
    {
        $this->mountAction('quickTask');
    }

    public function quickTaskAction(): Action
    {
        return Action::make('quickTask')
            ->model(Task::class)
            ->modalHeading('Nouvelle tâche')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Créer')
            ->schema(TaskForm::components(full: false))
            ->fillForm(['track' => TaskTrack::Inbox->value])
            ->extraModalFooterActions(fn (Action $action) => [
                $action->makeModalSubmitAction('createAnother', ['another' => true])->label('Créer et en ajouter une autre')->color('gray'),
            ])
            ->action(function (array $data, array $arguments): void {
                $task = Task::create($data);
                Notification::make()->title('Tâche créée : '.$task->name)->success()->send();
                $this->dispatch('gap-task-saved');

                if ($arguments['another'] ?? false) {
                    $this->replaceMountedAction('quickTask');
                }
            });
    }

    public function render(): View
    {
        return view('livewire.quick-task');
    }
}
