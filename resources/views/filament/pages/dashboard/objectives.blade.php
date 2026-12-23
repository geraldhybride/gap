{{-- Carte « Objectifs en cours » (0.16.1) : avancement, temps de la semaine, alerte sans activité depuis 14 jours. --}}
<x-filament::section heading="Objectifs en cours" icon="heroicon-o-trophy">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $objectivesUrl }}">Objectifs →</a></x-slot>
    @if ($objectives->isEmpty())
        <p class="gd-muted gd-empty">Aucun objectif en cours.</p>
    @else
        @foreach ($objectives as $objective)
            @php($figures = $objective->figures())
            @php($percent = $figures['total'] ? (int) round(100 * $figures['done'] / $figures['total']) : 0)
            <div class="gd-bar-row">
                <div class="gd-bar-head">
                    <a href="{{ \App\Filament\Resources\Objectives\ObjectiveResource::getUrl('view', ['record' => $objective]) }}">{{ $objective->name }}</a>
                    <span class="gd-muted">{{ $objective->progressLabel() ?? 'Aucune tâche' }}</span>
                </div>
                <div class="gd-bar" aria-hidden="true"><span class="gd-bar-bill" style="width: {{ $percent }}%"></span></div>
                <div class="gd-muted" style="font-size: .8rem; margin-top: .25rem;">
                    {{ \App\Support\Duration::format($objective->weekMinutes(), '0 min') }} cette semaine
                    @if ($objective->target_on) · <span @style(['color: var(--danger-600)' => $objective->isLate()])>visé le {{ $objective->target_on->format('d/m/Y') }}</span>@endif
                    @if ($objective->isIdle()) · <strong style="color: var(--warning-700)">sans activité depuis {{ (int) $objective->lastActivity()->startOfDay()->diffInDays(today()) }} jours</strong>@endif
                </div>
            </div>
        @endforeach
    @endif
</x-filament::section>
