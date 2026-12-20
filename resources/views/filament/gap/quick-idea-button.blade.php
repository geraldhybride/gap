{{-- Bouton « Idée » (ampoule) de la barre du haut (0.8.11) : demande de fonctionnalité, rubrique de l'écran affiché par défaut. --}}
<button type="button" class="lb-idea-button lb-idea-icon" title="Une idée pour GAP" aria-label="Une idée pour GAP"
    x-data x-on:click="Livewire.dispatch('gap-quick-idea', { section: @js(\App\Filament\GapNavigation::currentKey()) })">
    <x-filament::icon icon="heroicon-o-light-bulb" />
</button>
