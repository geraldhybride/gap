{{-- Dépôt rapide d'une idée (fin de page, 0.8.11) : composant Livewire ouvert par le bouton « Idée ». --}}
@auth
    @livewire(\App\Livewire\QuickIdea::class, key('gap-quick-idea'))
@endauth
