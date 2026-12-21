<?php

namespace App\Livewire;

use App\Filament\Resources\TimeEntries\TimeEntryResource;
use App\Filament\Support\TimeActions;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Time\TimeTracker;
use App\Support\Duration;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Saisies de temps d'une tâche (0.10.4), dans sa fiche (section « Saisies de temps » de TaskForm) : liste, ajout,
 * modification (même formulaire que Temps › Saisies), suppression. Chaque changement envoie « gap-task-saved » : les
 * cartes de la page (temps réalisé) se redessinent.
 */
class TaskTimeEntries extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public int $taskId;

    #[On('gap-timer-changed')]
    public function refreshEntries(): void {}

    public function table(Table $table): Table
    {
        $changed = fn () => $this->dispatch('gap-task-saved');

        return $table
            ->query(fn () => TimeEntry::query()->where('task_id', $this->taskId))
            ->defaultSort('started_at', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('started_at')->label('Quand')->dateTime('d/m/Y H:i')
                    ->description(fn (TimeEntry $record) => TimeEntry::SOURCES[$record->source] ?? null),
                TextColumn::make('minutes')->label('Durée')->alignEnd()
                    ->formatStateUsing(fn (?int $state) => Duration::format($state))
                    ->placeholder('en cours')
                    ->summarize(Summarizer::make()->label('Total')
                        ->using(fn ($query) => (int) $query->sum('minutes'))
                        ->formatStateUsing(fn ($state) => Duration::format((int) $state, '0 min'))),
                IconColumn::make('billable')->label('Facturable')->boolean()->alignCenter(),
                TextColumn::make('note')->label('Note')->wrap()->placeholder('—'),
            ])
            ->headerActions([
                Action::make('add')->label('Ajouter du temps')->icon(Heroicon::OutlinedPlus)->size('sm')
                    ->modalHeading('Ajouter du temps')->modalWidth('lg')->modalSubmitActionLabel('Enregistrer')
                    ->schema(fn () => TimeActions::logSchema(billable: TimeTracker::defaultBillable(Task::find($this->taskId)?->client)))
                    ->action(function (array $data) use ($changed) {
                        TimeActions::saveLog($data, Task::findOrFail($this->taskId));
                        $changed();
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Modifier')->iconButton()->modalHeading('Modifier la saisie')->modalWidth('2xl')
                    ->schema(fn (Schema $schema) => TimeEntryResource::form($schema))
                    ->mutateDataUsing(fn (array $data, TimeEntry $record) => TimeEntryResource::applyDuration($record, Arr::except($data, 'duration'), $data['duration'] ?? null))
                    ->after($changed),
                DeleteAction::make()->label('Supprimer')->iconButton()->modalHeading('Supprimer cette saisie ?')
                    ->after(function () use ($changed) {
                        $changed();
                        $this->dispatch('gap-timer-changed')->to(RunningTimer::class);
                    }),
            ])
            ->emptyStateHeading('Aucun temps saisi')
            ->emptyStateDescription('Démarrez le chrono (▶) ou ajoutez du temps.')
            ->emptyStateIcon(Heroicon::OutlinedClock);
    }

    public function render(): View
    {
        return view('livewire.task-time-entries');
    }
}
