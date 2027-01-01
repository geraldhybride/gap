<x-filament::section heading="7 prochains jours" description="Échéances à venir" icon="heroicon-o-calendar">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $weekUrl }}">Vue Semaine →</a></x-slot>
    @if ($upcoming->isEmpty())
        <p class="gd-muted gd-empty">Aucune échéance dans les 7 prochains jours.</p>
    @else
        @include('filament.pages.dashboard._tasks', ['rows' => $upcoming, 'mode' => 'due'])
        @if ($upcomingCount > $upcoming->count())
            <a class="gd-more" href="{{ $upcomingUrl }}">Voir les {{ $upcomingCount }} tâches →</a>
        @endif
    @endif
</x-filament::section>
