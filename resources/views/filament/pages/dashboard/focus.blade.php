<x-filament::section heading="À faire aujourd'hui" description="Tâches du jour et en retard" icon="heroicon-o-check-circle">
    @if ($focus->isEmpty())
        <p class="gd-muted gd-empty">Rien pour aujourd'hui, et aucun retard.</p>
    @else
        @include('filament.pages.dashboard._tasks', ['rows' => $focus, 'mode' => 'due'])
        @if ($focusCount > $focus->count())
            <a class="gd-more" href="{{ $late ? $lateUrl : $todayUrl }}">Voir les {{ $focusCount }} tâches →</a>
        @endif
    @endif
</x-filament::section>
