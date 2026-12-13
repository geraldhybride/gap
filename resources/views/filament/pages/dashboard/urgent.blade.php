<x-filament::section heading="Urgentes" description="Tâches à l'état « Urgent »" icon="heroicon-o-fire">
    @if ($urgent->isEmpty())
        <p class="gd-muted gd-empty">Aucune tâche urgente.</p>
    @else
        @include('filament.pages.dashboard._tasks', ['rows' => $urgent, 'mode' => 'due'])
        @if ($urgentCount > $urgent->count())
            <a class="gd-more" href="{{ $urgentUrl }}">Voir les {{ $urgentCount }} tâches →</a>
        @endif
    @endif
</x-filament::section>
