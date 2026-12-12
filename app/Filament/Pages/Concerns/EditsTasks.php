<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\TaskState;
use App\Filament\Support\TaskForm;
use App\Filament\Support\TimeActions;
use App\Models\Task;
use App\Services\Time\TimeTracker;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;

/**
 * Pages de tâches hors du tableau (kanban, semaine, terminées) : une carte ouvre la fiche dans une fenêtre
 * (mountAction('editTask', { task: id })), son bouton ✓ la termine, et la page se redessine après une saisie rapide.
 */
trait EditsTasks
{
    #[On('gap-task-saved')]
    public function refreshTasks(): void
    {
        // Le simple aller-retour redessine la page.
    }

    public function finishTask(int $task): void
    {
        $record = Task::findOrFail($task);
        $record->update(['state' => TaskState::Done]);
        Notification::make()->title('Terminée : '.$record->name)->success()->send();
    }

    public function startTimer(int $task): void
    {
        TimeActions::start(Task::findOrFail($task));
        $this->dispatch('gap-timer-changed');
    }

    public function logTimeAction(): Action
    {
        return Action::make('logTime')
            ->modalHeading(fn (array $arguments) => 'Temps passé : '.Task::find($arguments['task'] ?? 0)?->name)
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema(fn (array $arguments) => TimeActions::logSchema(billable: TimeTracker::defaultBillable(Task::find($arguments['task'] ?? 0)?->client)))
            ->action(fn (array $data, array $arguments) => TimeActions::saveLog($data, Task::findOrFail($arguments['task'] ?? 0)));
    }

    public function editTaskAction(): Action
    {
        return Action::make('editTask')
            ->modalHeading('Tâche')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema(TaskForm::components())
            ->fillForm(fn (array $arguments) => Task::findOrFail($arguments['task'] ?? 0)->formData())
            ->action(fn (array $data, array $arguments) => Task::findOrFail($arguments['task'] ?? 0)->update($data));
    }
}
