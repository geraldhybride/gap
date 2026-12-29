<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\TaskState;
use App\Filament\Support\TaskForm;
use App\Filament\Support\TimeActions;
use App\Livewire\RunningTimer;
use App\Models\Task;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Time\TimeTracker;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;

/**
 * Pages de tâches hors du tableau (kanban, semaine, terminées) : une carte ouvre la fiche dans une fenêtre
 * (mountAction('editTask', { task: id })), ▶ démarre son chrono (ensuite ⏸ / ▶ toggleTimer, ⏹ = événement
 * gap-timer-stop vers RunningTimer), son bouton ✓ la termine, ⧉ la duplique (duplicateTask), la corbeille la
 * supprime (deleteTask), « Reporter » change la date promise d'un engagement en alerte (postponeTask), et la page se redessine après une saisie rapide.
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

    /**
     * « Reporter » (0.20.0) : nouvelle date promise d'un engagement dépassé ou intenable, déjà remplie avec la première
     * date tenable (CommitmentPlanner::advise()). Motif obligatoire, comme dans la fiche. Le jour prévu ne change que si
     * la case est cochée.
     */
    public function postponeTaskAction(): Action
    {
        $task = fn (array $arguments): Task => Task::query()->with('client')->withSum('timeEntries', 'minutes')->findOrFail($arguments['task'] ?? 0);
        $first = fn (Task $task): CarbonImmutable => $task->promised_on->addDay()->max(CarbonImmutable::today());

        return Action::make('postponeTask')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->modalHeading(fn (array $arguments) => 'Reporter « '.$task($arguments)->name.' »')
            ->modalDescription(function (array $arguments) use ($task) {
                $record = $task($arguments);
                $reports = $record->commitmentChanges()->whereNotNull('old_promised_on')->count();

                return implode(' · ', array_filter([
                    $record->client?->name, 'promis le '.$record->promised_on?->format('d/m/Y'),
                    'reste à faire '.Duration::format(CommitmentPlanner::remaining($record), '0 min'),
                    $reports ? 'déjà changé '.$reports.' fois' : null,
                ]));
            })
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Reporter')
            ->fillForm(function (array $arguments) use ($task, $first) {
                $record = $task($arguments);
                $earliest = CommitmentPlanner::advise((int) $record->planned_minutes, null, $record->id, (int) $record->time_entries_sum_minutes)['earliest'];

                return ['promised_on' => $earliest?->greaterThanOrEqualTo($first($record)) ? $earliest->toDateString() : null];
            })
            ->schema(fn (array $arguments) => [
                DatePicker::make('promised_on')->label('Nouvelle date promise au client')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()
                    ->live()->required()->minDate($first($task($arguments))),
                Text::make(fn (Get $get) => self::postponeAdvice($task($arguments), $get('promised_on'))['text'] ?? '')
                    ->color(fn (Get $get) => self::postponeAdvice($task($arguments), $get('promised_on'))['color'] ?? 'gray')
                    ->weight(fn (Get $get) => (self::postponeAdvice($task($arguments), $get('promised_on'))['color'] ?? null) === 'danger' ? FontWeight::Bold : null),
                TextInput::make('promise_reason')->label('Motif')->required()->maxLength(500)
                    ->placeholder('ex. renégocié avec le client')
                    ->datalist(['Renégocié avec le client', 'Attente du client', 'Charge trop forte', 'Temps sous-estimé']),
                Checkbox::make('move_due')->label('Prévoir aussi la tâche ce jour-là')
                    ->helperText(fn () => 'Jour prévu actuel : '.($task($arguments)->due_on?->format('d/m/Y') ?? 'aucun').'.'),
            ])
            ->action(function (array $data, array $arguments) use ($task) {
                $record = $task($arguments);
                $record->update(['promised_on' => $data['promised_on'], 'promise_reason' => $data['promise_reason']]
                    + (($data['move_due'] ?? false) ? ['due_on' => $data['promised_on']] : []));
                Notification::make()->title('Reporté au '.$record->promised_on->translatedFormat('l d/m/Y').' : '.$record->name)
                    ->body('Pensez à prévenir le client : GAP ne lui envoie rien.')->success()->send();
            });
    }

    /** @return ?array{text: string, color: string} même conseil que dans la fiche de la tâche */
    private static function postponeAdvice(Task $task, mixed $date): ?array
    {
        return TaskForm::advice($task->id, (int) $task->planned_minutes, filled($date) ? CarbonImmutable::parse(substr((string) $date, 0, 10)) : null);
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
