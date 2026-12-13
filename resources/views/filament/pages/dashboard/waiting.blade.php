<x-filament::section heading="En attente" description="Tâches en attente d'un retour" icon="heroicon-o-pause-circle">
    @if ($waiting->isEmpty())
        <p class="gd-muted gd-empty">Aucune tâche en attente.</p>
    @else
        @include('filament.pages.dashboard._tasks', ['rows' => $waiting, 'mode' => 'due'])
        @if ($waitingCount > $waiting->count())
            <a class="gd-more" href="{{ $waitingUrl }}">Voir les tâches en attente →</a>
        @endif
    @endif
</x-filament::section>
