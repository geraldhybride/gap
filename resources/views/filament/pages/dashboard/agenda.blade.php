<x-filament::section heading="Agenda du jour" icon="heroicon-o-calendar-days">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $weekUrl }}">Voir la semaine →</a></x-slot>
    @if (! $calendar)
        <p class="gd-muted gd-empty">Google Agenda n'est pas connecté (Réglages › Connexions) : la carte s'affichera une fois connecté.</p>
    @else
        @forelse ($agenda as $event)
            <div class="gd-event">
                <span class="gd-event-time">{{ $event->timeLabel() }}</span>
                <span>{{ $event->summary }}@if ($event->task)<span class="gd-kpi-label"> · tâche de GAP</span>@endif</span>
            </div>
        @empty
            <p class="gd-muted gd-empty">Aucun rendez-vous aujourd'hui.</p>
        @endforelse
    @endif
</x-filament::section>
