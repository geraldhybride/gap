<?php

namespace App\Livewire;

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
 * Chrono en cours, dans la barre du haut (crochet USER_MENU_BEFORE) : tâche, temps écoulé (compté par le navigateur),
 * bouton Arrêter. Un chrono oublié (TimeEntry::isForgotten) passe en rouge et s'arrête à l'heure choisie.
 * Redessiné par l'événement « gap-timer-changed ».
 */
class RunningTimer extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[On('gap-timer-changed')]
    public function refreshTimer(): void {}

    public function stop(): void
    {
        $entry = app(TimeTracker::class)->running();
        if (! $entry) {
            return;
        }
        if ($entry->isForgotten()) {
            $this->mountAction('stopAt');

            return;
        }
        app(TimeTracker::class)->stop($entry);
        Notification::make()->title('Chrono arrêté : '.Duration::format($entry->minutes))->body($entry->label())->success()->send();
        $this->dispatch('gap-timer-changed');
    }

    public function stopAtAction(): Action
    {
        return Action::make('stopAt')
            ->modalHeading('Chrono oublié ?')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Arrêter')
            ->schema(fn () => [
                Text::make(fn () => 'Démarré le '.app(TimeTracker::class)->running()?->started_at->format('d/m/Y à H:i')
                    .' sur « '.app(TimeTracker::class)->running()?->label().' ». À quelle heure avez-vous arrêté ?'),
                DateTimePicker::make('ended_at')->label('Fin du travail')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')
                    ->default(fn () => now())->required()->maxDate(now()),
            ])
            ->action(function (array $data) {
                $entry = app(TimeTracker::class)->running();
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

    public function render(): View
    {
        $entry = app(TimeTracker::class)->running();

        return view('livewire.running-timer', [
            'entry' => $entry,
            'forgotten' => $entry?->isForgotten() ?? false,
        ]);
    }
}
