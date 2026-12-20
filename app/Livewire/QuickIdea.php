<?php

namespace App\Livewire;

use App\Filament\Support\FeatureRequestForm;
use App\Models\FeatureRequest;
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
 * Bouton « Idée » de la barre du haut (0.8.11) : dépose une demande de fonctionnalité sans quitter l'écran. Le bouton
 * envoie l'événement « gap-quick-idea » avec la rubrique de l'écran affiché, proposée par défaut.
 */
class QuickIdea extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[On('gap-quick-idea')]
    public function open(?string $section = null): void
    {
        $this->mountAction('quickIdea', ['section' => $section]);
    }

    public function quickIdeaAction(): Action
    {
        return Action::make('quickIdea')
            ->model(FeatureRequest::class)
            ->modalHeading('Une idée pour GAP')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Déposer')
            ->schema(FeatureRequestForm::components(full: false))
            ->fillForm(fn (array $arguments) => [
                'section' => array_key_exists($arguments['section'] ?? '', FeatureRequest::sections()) ? $arguments['section'] : 'general',
            ])
            ->action(function (array $data): void {
                $request = FeatureRequest::create($data + ['author' => auth()->user()?->name ?: 'Gérald', 'source' => 'app']);
                Notification::make()->title('Demande n° '.$request->id.' déposée')->success()
                    ->actions([Action::make('see')->label('Voir les demandes')->url($request->url())])
                    ->send();
            });
    }

    public function render(): View
    {
        return view('livewire.quick-idea');
    }
}
