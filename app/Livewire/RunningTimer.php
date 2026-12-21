<?php

namespace App\Livewire;

use App\Models\TimeEntry;
use App\Services\Time\TimeTracker;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * Chronos ouverts, dans la barre du haut (crochet USER_MENU_BEFORE), 0.8.0 : le plus récent en marche est affiché
 * (tâche, temps compté par le navigateur, Pause/Reprendre, Arrêter) ; « +N » déplie la liste de tous les chronos
 * ouverts. Un chrono oublié (TimeEntry::isForgotten) passe en rouge ; en marche, il s'arrête à l'heure choisie.
 * Redessiné par l'événement « gap-timer-changed » et relu toutes les 30 secondes (chronos de l'extension Chrome).
 */
class RunningTimer extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[On('gap-timer-changed')]
    public function refreshTimer(): void {}

    /** Bouton « Arrêter » d'une carte de tâche (0.10.2) : même arrêt qu'ici (heure de fin demandée si oublié). */
    #[On('gap-timer-stop')]
    public function stopFromCard(int $entry): void
    {
        $this->stop($entry);
    }

    public function pause(int $entry): void
    {
        if ($found = $this->entry($entry)) {
            app(TimeTracker::class)->pause($found);
        }
        $this->dispatch('gap-timer-changed');
    }

    public function resume(int $entry): void
    {
        if ($found = $this->entry($entry)) {
            app(TimeTracker::class)->resume($found);
        }
        $this->dispatch('gap-timer-changed');
    }

    public function stop(int $entry): void
    {
        $found = $this->entry($entry);
        if (! $found) {
            return;
        }
        if ($found->isForgotten() && ! $found->isPaused()) {
            $this->mountAction('stopAt', ['entry' => $found->id]);

            return;
        }
        app(TimeTracker::class)->stop($found);
        Notification::make()->title('Chrono arrêté : '.Duration::format($found->minutes))->body($found->label())->success()->send();
        $this->dispatch('gap-timer-changed');
    }

    public function stopAtAction(): Action
    {
        return Action::make('stopAt')
            ->modalHeading('Chrono oublié ?')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Arrêter')
            ->schema(fn (array $arguments) => [
                Text::make(fn () => ($e = $this->entry((int) ($arguments['entry'] ?? 0)))
                    ? 'Démarré le '.$e->started_at->timezone(config('app.timezone'))->format('d/m/Y à H:i').' sur « '.$e->label().' ». À quelle heure avez-vous arrêté ?'
                    : 'Ce chrono est déjà arrêté.'),
                DateTimePicker::make('ended_at')->label('Fin du travail')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')
                    ->default(fn () => now())->required()->maxDate(now()),
            ])
            ->action(function (array $data, array $arguments) {
                $entry = $this->entry((int) ($arguments['entry'] ?? 0));
                if (! $entry) {
                    return;
                }
                try {
                    app(TimeTracker::class)->stop($entry, CarbonImmutable::parse($data['ended_at']));
                    Notification::make()->title('Chrono arrêté : '.Duration::format($entry->minutes))->body($entry->label())->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Arrêt impossible')->body($e->getMessage())->danger()->send();
                }
                $this->dispatch('gap-timer-changed');
            });
    }

    private function entry(int $id): ?TimeEntry
    {
        return TimeEntry::query()->running()->with(['task', 'client'])->find($id);
    }

    public function render(): View
    {
        $entries = app(TimeTracker::class)->open();
        $primary = $entries->first(fn (TimeEntry $e) => ! $e->isPaused()) ?? $entries->first();

        return view('livewire.running-timer', [
            'entries' => $entries->sortBy(fn (TimeEntry $e) => $e->is($primary) ? 0 : 1, SORT_REGULAR)->values(),
            'primary' => $primary,
        ]);
    }
}
