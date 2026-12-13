@php
    use App\Filament\Pages\Dashboard;
    use App\Support\Duration;
@endphp
<x-filament-panels::page>
    <style>
        .gd-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr)); }
        @media (max-width: 640px) { .gd-kpis { gap: .6rem; } .gd-kpi { padding: .8rem 1rem; } .gd-kpi-value { font-size: 1.35rem; } }
        .gd-kpi { display: block; background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; color: inherit; text-decoration: none; }
        a.gd-kpi:hover { box-shadow: var(--lb-shadow), 0 0 0 2px var(--primary-200); }
        .gd-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gd-kpi-label, .gd-muted { font-size: .8rem; color: var(--gray-500); }
        .gd-grid { display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); align-items: start; }
        .gd-list { list-style: none; margin: 0; padding: 0; }
        .gd-row { display: flex; gap: .75rem; align-items: baseline; justify-content: space-between; padding: .5rem 0; border-top: 1px solid var(--gray-200); font-size: .9rem; }
        .gd-row:first-child { border-top: 0; padding-top: 0; }
        .dark .gd-row { border-color: var(--gray-700); }
        .gd-row a { color: inherit; text-decoration: none; min-width: 0; }
        .gd-row a:hover .gd-name { color: var(--primary-600); text-decoration: underline; }
        .dark .gd-row a:hover .gd-name { color: var(--primary-400); }
        .gd-name { font-weight: 500; }
        .gd-client { display: block; font-size: .78rem; color: var(--gray-500); }
        .gd-due { flex: none; font-size: .8rem; color: var(--gray-500); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .gd-due-late { color: var(--danger-600); font-weight: 600; }
        .gd-more { display: inline-block; margin-top: .75rem; font-size: .85rem; font-weight: 600; color: var(--primary-600); text-decoration: none; }
        .dark .gd-more { color: var(--primary-400); }
        .gd-more:hover { text-decoration: underline; }
        .gd-event { display: grid; grid-template-columns: 7.5rem 1fr; gap: .75rem; padding: .4rem 0; border-top: 1px solid var(--gray-200); font-size: .9rem; }
        .gd-event:first-child { border-top: 0; }
        .dark .gd-event { border-color: var(--gray-700); }
        .gd-event-time { font-weight: 600; color: var(--primary-700); font-variant-numeric: tabular-nums; }
        .dark .gd-event-time { color: var(--primary-300); }
        .gd-alert { border-radius: 1rem; padding: .85rem 1.1rem; background: var(--danger-50); color: var(--danger-700); font-size: .9rem; }
        .gd-bar-row { padding: .45rem 0; font-size: .9rem; }
        .gd-bar-head { display: flex; justify-content: space-between; gap: .75rem; }
        .gd-bar { position: relative; height: .45rem; margin-top: .3rem; border-radius: 999px; background: var(--gray-100); overflow: hidden; }
        .dark .gd-bar { background: var(--gray-800); }
        .gd-bar span { position: absolute; inset: 0 auto 0 0; border-radius: inherit; }
        .gd-bar .gd-bar-all { background: var(--primary-200); }
        .gd-bar .gd-bar-bill { background: var(--primary-600); }
        .dark .gd-bar .gd-bar-all { background: var(--primary-900); }
        .dark .gd-bar .gd-bar-bill { background: var(--primary-400); }
        .gd-figures { display: grid; grid-template-columns: repeat(3, 1fr); gap: .75rem; }
        .gd-figure-value { font-size: 1.25rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gd-unread { font-weight: 700; }
    </style>

    @if ($timer?->isForgotten())
        <div class="gd-alert" role="alert">Chrono oublié ? Il tourne depuis le {{ $timer->started_at->format('d/m à H:i') }} sur « {{ $timer->label() }} ». Arrêtez-le depuis la barre du haut, en indiquant l'heure de fin.</div>
    @endif

    <div class="gd-kpis">
        <a class="gd-kpi" href="{{ $timeUrl }}"><div class="gd-kpi-value">{{ Duration::format($today['minutes'], '0 min') }}</div><div class="gd-kpi-label">Temps passé aujourd'hui</div></a>
        <a class="gd-kpi" href="{{ $timeUrl }}"><div class="gd-kpi-value">{{ Duration::format($week['minutes'], '0 min') }}</div><div class="gd-kpi-label">Cette semaine{{ $week['share'] !== null ? ', '.round($week['share'] * 100).' % facturable' : '' }}</div></a>
        <a class="gd-kpi" href="{{ $todayUrl }}"><div class="gd-kpi-value">{{ $dueToday }}</div><div class="gd-kpi-label">Tâches pour aujourd'hui</div></a>
        <a class="gd-kpi" href="{{ $lateUrl }}"><div class="gd-kpi-value" @if ($late) style="color: var(--danger-600)" @endif>{{ $late }}</div><div class="gd-kpi-label">Tâches en retard</div></a>
        <a class="gd-kpi" href="{{ $inboxUrl }}"><div class="gd-kpi-value">{{ $inboxCount }}</div><div class="gd-kpi-label">Dans l'Inbox, à trier</div></a>
    </div>

    <div class="gd-grid">
        <x-filament::section heading="À faire aujourd'hui" description="Tâches du jour et en retard" icon="heroicon-o-check-circle">
            @if ($focus->isEmpty())
                <p class="gd-muted" style="margin: 0">Rien pour aujourd'hui, et aucun retard.</p>
            @else
                <ul class="gd-list">
                    @foreach ($focus as $task)
                        <li class="gd-row">
                            <a href="{{ Dashboard::taskUrl($task) }}"><span class="gd-name">{{ $task->name ?: '(sans titre)' }}</span>@if ($task->client)<span class="gd-client">{{ $task->client->name }}</span>@endif</a>
                            <span @class(['gd-due', 'gd-due-late' => $task->isLate()])>{{ $task->dueLabel() }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($focusCount > $focus->count())
                    <a class="gd-more" href="{{ $late ? $lateUrl : $todayUrl }}">Voir les {{ $focusCount }} tâches →</a>
                @endif
            @endif
        </x-filament::section>

        @if ($calendar)
            <x-filament::section heading="Agenda du jour" icon="heroicon-o-calendar-days">
                <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $weekUrl }}">Voir la semaine →</a></x-slot>
                @forelse ($agenda as $event)
                    <div class="gd-event">
                        <span class="gd-event-time">{{ $event->timeLabel() }}</span>
                        <span>{{ $event->summary }}@if ($event->task)<span class="gd-kpi-label"> · tâche de GAP</span>@endif</span>
                    </div>
                @empty
                    <p class="gd-muted" style="margin: 0">Aucun rendez-vous aujourd'hui.</p>
                @endforelse
            </x-filament::section>
        @endif

        <x-filament::section heading="7 prochains jours" description="Échéances à venir" icon="heroicon-o-calendar">
            <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $weekUrl }}">Vue Semaine →</a></x-slot>
            @if ($upcoming->isEmpty())
                <p class="gd-muted" style="margin: 0">Aucune échéance dans les 7 prochains jours.</p>
            @else
                <ul class="gd-list">
                    @foreach ($upcoming as $task)
                        <li class="gd-row">
                            <a href="{{ Dashboard::taskUrl($task) }}"><span class="gd-name">{{ $task->name ?: '(sans titre)' }}</span>@if ($task->client)<span class="gd-client">{{ $task->client->name }}</span>@endif</a>
                            <span class="gd-due">{{ $task->dueLabel() }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($upcomingCount > $upcoming->count())
                    <a class="gd-more" href="{{ $listUrl }}">Voir les {{ $upcomingCount }} tâches →</a>
                @endif
            @endif
        </x-filament::section>

        <x-filament::section heading="Inbox à trier" description="Dernières tâches arrivées, sans suivi décidé" icon="heroicon-o-inbox-arrow-down">
            @if ($inbox->isEmpty())
                <p class="gd-muted" style="margin: 0">L'Inbox est vide.</p>
            @else
                <ul class="gd-list">
                    @foreach ($inbox as $task)
                        <li class="gd-row">
                            <a href="{{ Dashboard::taskUrl($task) }}"><span class="gd-name">{{ $task->name ?: '(sans titre)' }}</span>@if ($task->client)<span class="gd-client">{{ $task->client->name }}</span>@endif</a>
                            <span class="gd-due">{{ $task->created_at?->format('d/m') }}</span>
                        </li>
                    @endforeach
                </ul>
                <a class="gd-more" href="{{ $inboxUrl }}">Trier les {{ $inboxCount }} tâches de l'Inbox →</a>
            @endif
        </x-filament::section>

        <x-filament::section heading="Temps de la semaine par client" description="En foncé, la part facturable" icon="heroicon-o-clock">
            <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $timeUrl }}">Détail →</a></x-slot>
            @if (! $clients)
                <p class="gd-muted" style="margin: 0">Aucun temps saisi cette semaine.</p>
            @else
                @foreach ($clients as $row)
                    <div class="gd-bar-row">
                        <div class="gd-bar-head"><span>{{ $row['client']?->name ?? 'Sans client' }}</span><span class="gd-muted">{{ Duration::format($row['minutes'], '0 min') }}</span></div>
                        <div class="gd-bar" aria-hidden="true">
                            <span class="gd-bar-all" style="width: {{ $clientsMax ? round($row['minutes'] / $clientsMax * 100, 1) : 0 }}%"></span>
                            <span class="gd-bar-bill" style="width: {{ $clientsMax ? round($row['billable'] / $clientsMax * 100, 1) : 0 }}%"></span>
                        </div>
                    </div>
                @endforeach
            @endif
        </x-filament::section>

        <x-filament::section heading="Terminées cette semaine" icon="heroicon-o-flag">
            <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ \App\Filament\Pages\TasksDone::getUrl() }}">Voir →</a></x-slot>
            <div class="gd-figures">
                <div><div class="gd-figure-value">{{ $flow['tasks'] }}</div><div class="gd-muted">tâches terminées</div></div>
                <div><div class="gd-figure-value">{{ $flow['avg_lead'] !== null ? Duration::format($flow['avg_lead'], '—') : '—' }}</div><div class="gd-muted">lead time moyen</div></div>
                <div><div class="gd-figure-value">{{ $flow['ratio'] !== null ? number_format($flow['ratio'] * 100, 1, ',', ' ').' %' : '—' }}</div><div class="gd-muted">touch time / lead time</div></div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Agents" icon="heroicon-o-cpu-chip">
            <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $reportsUrl }}">Comptes rendus →</a></x-slot>
            @if ($nextAgent)
                <p class="gd-muted" style="margin: 0 0 .5rem">Prochain lancement : <strong>{{ $nextAgent->name }}</strong>, {{ $nextAgent->next_run_at->timezone(config('app.timezone'))->translatedFormat('D j/m à H:i') }}</p>
            @endif
            @if ($reports->isEmpty())
                <p class="gd-muted" style="margin: 0">Aucun compte rendu reçu. <a class="gd-more" style="margin: 0" href="{{ $agentsUrl }}">Registre des agents →</a></p>
            @else
                @if ($unread)<p style="margin: 0 0 .5rem; font-size: .9rem"><span class="gd-unread">{{ $unread }}</span> compte{{ $unread > 1 ? 's' : '' }} rendu{{ $unread > 1 ? 's' : '' }} non lu{{ $unread > 1 ? 's' : '' }}</p>@endif
                <ul class="gd-list">
                    @foreach ($reports as $report)
                        <li class="gd-row">
                            <span><span @class(['gd-name', 'gd-unread' => ! $report->read_at])>{{ $report->title }}</span><span class="gd-client">{{ $report->agent }}</span></span>
                            <span class="gd-due">{{ $report->created_at?->format('d/m H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
