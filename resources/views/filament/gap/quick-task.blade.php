{{-- Saisie rapide (fin de page) : composant Livewire, et touche N hors d'un champ de saisie ou d'une fenêtre ouverte. --}}
@auth
    @livewire(\App\Livewire\QuickTask::class, key('gap-quick-task'))
    <script>
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'n' && event.key !== 'N') return;
            if (event.ctrlKey || event.metaKey || event.altKey || event.repeat) return;
            const target = event.target;
            if (target.closest('input, textarea, select, [contenteditable], .fi-modal-window')) return;
            if (document.querySelector('.fi-modal-window')?.offsetParent) return;
            event.preventDefault();
            Livewire.dispatch('gap-quick-task');
        });
    </script>
@endauth
