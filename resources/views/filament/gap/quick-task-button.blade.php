{{-- Bouton « Nouvelle tâche » de la barre du haut (raccourci : touche N). --}}
<button type="button" class="lb-idea-button" title="Nouvelle tâche (touche N)"
    x-data x-on:click="Livewire.dispatch('gap-quick-task')">
    <x-filament::icon icon="heroicon-o-plus" />
    <span>Tâche</span>
</button>
