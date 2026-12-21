<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\TaskState;
use App\Filament\Support\TaskForm;
use App\Filament\Support\TimeActions;
use App\Livewire\RunningTimer;
use App\Models\Task;
use App\Services\Time\TimeTracker;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;

/**
 * Pages de tâches hors du tableau (kanban, semaine, terminées) : une carte ouvre la fiche dans une fenêtre
 * (mountAction('editTask', { task: id })), ▶ démarre son chrono (ensuite ⏸ / ▶ toggleTimer, ⏹ = événement
 * gap-timer-stop vers RunningTimer), son bouton ✓ la termine, ⧉ la duplique (duplicateTask), la corbeille la
 * supprime (deleteTask), et la page se redessine après une saisie rapide.
 */
trait EditsTasks
{
    #[On('gap-task-saved')]
    #[On('gap-timer-changed')]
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

    /** Bouton « Dupliquer » de la carte : la copie se place à côté (même jour, même colonne). */
    public function duplicateTask(int $task): void
    {
        $copy = Task::findOrFail($task)->duplicate();
        Notification::make()->title('Dupliquée : '.$copy->name)->success()->send();
    }

    public function startTimer(int $task): void
    {
        TimeActions::start(Task::findOrFail($task));
        $this->dispatch('gap-timer-changed')->to(RunningTimer::class); // la page se redessine déjà elle-même
    }

    /** Pause ou reprise du chrono ouvert de la tâche, depuis sa carte (0.10.2). L'arrêt passe par la barre du haut (RunningTimer). */
    public function toggleTimer(int $task): void
    {
        $entry = Task::findOrFail($task)->openTimer;
        if (! $entry) {
            return;
        }
        $tracker = app(TimeTracker::class);
        $entry->isPaused() ? $tracker->resume($entry) : $tracker->pause($entry);
        $this->dispatch('gap-timer-changed')->to(RunningTimer::class); // la page se redessine déjà elle-même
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

    /** Suppression d'une tâche, après confirmation. Ses saisies de temps restent (sur le client), sans tâche. */
    public function deleteTaskAction(): Action
    {
        return Action::make('deleteTask')
            ->requiresConfirmation()
            ->color('danger')
            ->icon(Heroicon::OutlinedTrash)
            ->modalHeading(fn (array $arguments) => 'Supprimer « '.Task::find($arguments['task'] ?? 0)?->name.' » ?')
            ->modalDescription(fn (array $arguments) => Task::find($arguments['task'] ?? 0)?->timeEntries()->exists()
                ? 'La tâche sera supprimée définitivement. Son temps passé reste compté pour le client.'
                : 'La tâche sera supprimée définitivement.')
            ->modalSubmitActionLabel('Supprimer')
            ->action(function (array $arguments) {
                $task = Task::find($arguments['task'] ?? 0);
                if (! $task) {
                    return;
                }
                $name = $task->name;
                $task->delete();
                Notification::make()->title('Supprimée : '.$name)->success()->send();
            });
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
