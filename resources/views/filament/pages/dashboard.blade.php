<x-filament-panels::page>
    <style>
        .gd-steps { list-style: none; margin: 0; padding: 0; display: grid; gap: .25rem; }
        .gd-step { display: grid; grid-template-columns: 1.75rem 4rem 1fr; gap: .75rem; align-items: baseline; padding: .6rem .25rem; border-top: 1px solid var(--gray-200); }
        .gd-step:first-child { border-top: 0; }
        .dark .gd-step { border-color: var(--gray-700); }
        .gd-dot { width: .75rem; height: .75rem; border-radius: 999px; border: 2px solid var(--gray-300); justify-self: center; align-self: center; }
        .gd-done .gd-dot { background: var(--success-600); border-color: var(--success-600); }
        .gd-current .gd-dot { background: var(--primary-600); border-color: var(--primary-600); box-shadow: 0 0 0 4px var(--primary-100); }
        .gd-version { font-size: .8rem; color: var(--gray-500); font-variant-numeric: tabular-nums; }
        .gd-name { font-weight: 600; }
        .gd-text { display: block; font-size: .85rem; color: var(--gray-500); }
        .gd-next .gd-name { color: var(--gray-500); font-weight: 500; }
        .gd-badge { margin-left: .5rem; font-size: .7rem; font-weight: 600; padding: .1rem .45rem; border-radius: 999px; background: var(--primary-50); color: var(--primary-700); }
    </style>

    <style>
        .gd-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
        .gd-kpi { display: block; background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; color: inherit; text-decoration: none; }
        .gd-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gd-kpi-label { font-size: .8rem; color: var(--gray-500); }
        .gd-event { display: grid; grid-template-columns: 7.5rem 1fr; gap: .75rem; padding: .4rem 0; border-top: 1px solid var(--gray-200); font-size: .9rem; }
        .gd-event:first-child { border-top: 0; }
        .dark .gd-event { border-color: var(--gray-700); }
        .gd-event-time { font-weight: 600; color: var(--primary-700); font-variant-numeric: tabular-nums; }
        .dark .gd-event-time { color: var(--primary-300); }
        .gd-alert { border-radius: 1rem; padding: .85rem 1.1rem; background: var(--danger-50); color: var(--danger-700); font-size: .9rem; }
    </style>

    @if ($timer?->isForgotten())
        <div class="gd-alert" role="alert">Chrono oublié ? Il tourne depuis le {{ $timer->started_at->format('d/m à H:i') }} sur « {{ $timer->label() }} ». Arrêtez-le depuis la barre du haut, en indiquant l'heure de fin.</div>
    @endif

    <div class="gd-kpis">
        <a class="gd-kpi" href="{{ $timeUrl }}"><div class="gd-kpi-value">{{ \App\Support\Duration::format($today['minutes'], '0 min') }}</div><div class="gd-kpi-label">Temps passé aujourd'hui</div></a>
        <a class="gd-kpi" href="{{ $timeUrl }}"><div class="gd-kpi-value">{{ \App\Support\Duration::format($week['minutes'], '0 min') }}</div><div class="gd-kpi-label">Cette semaine{{ $week['share'] !== null ? ', '.round($week['share'] * 100).' % facturable' : '' }}</div></a>
        <div class="gd-kpi"><div class="gd-kpi-value">{{ $dueToday }}</div><div class="gd-kpi-label">Tâches pour aujourd'hui</div></div>
        <div class="gd-kpi"><div class="gd-kpi-value" @if ($late) style="color: var(--danger-600)" @endif>{{ $late }}</div><div class="gd-kpi-label">Tâches en retard</div></div>
    </div>

    @if ($calendar)
        <x-filament::section heading="Agenda du jour" icon="heroicon-o-calendar-days">
            <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $weekUrl }}">Voir la semaine →</a></x-slot>
            @forelse ($agenda as $event)
                <div class="gd-event">
                    <span class="gd-event-time">{{ $event->timeLabel() }}</span>
                    <span>{{ $event->summary }}@if ($event->task)<span class="gd-kpi-label"> · tâche de GAP</span>@endif</span>
                </div>
            @empty
                <p class="gd-kpi-label" style="margin: 0">Aucun rendez-vous aujourd'hui.</p>
            @endforelse
        </x-filament::section>
    @endif

    <x-filament::section heading="Construction de GAP" description="Huit étapes, chacune mise en ligne et validée avant la suivante." icon="heroicon-o-map">
        <ol class="gd-steps">
            @foreach ($steps as $step)
                <li class="gd-step gd-{{ $step['state'] }}">
                    <span class="gd-dot" aria-hidden="true"></span>
                    <span class="gd-version">{{ $step['version'] }}</span>
                    <span>
                        <span class="gd-name">{{ $step['name'] }}</span>
                        @if ($step['state'] === 'current')<span class="gd-badge">en cours</span>@endif
                        <span class="gd-text">{{ $step['text'] }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </x-filament::section>
</x-filament-panels::page>
