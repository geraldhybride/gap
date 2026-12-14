<x-filament-panels::page>
    @include('filament.gap.tasks.styles')
    <style>
        .gc-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
        .gc-kpi { background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; }
        .gc-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gc-kpi-label { font-size: .8rem; color: var(--lb-muted); }
        .gc-sites { list-style: none; margin: 0; padding: 0; display: grid; gap: .35rem; font-size: .9rem; }
        .gc-sites a { color: var(--primary-600); }
        /* Notes d'intervention (0.7.8) */
        .gn-list { display: flex; flex-direction: column; gap: 1rem; }
        .gn-note { display: grid; grid-template-columns: 6.5rem minmax(0, 1fr); gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--lb-line); }
        .gn-note:last-child { border-bottom: 0; padding-bottom: 0; }
        .gn-date { font-size: .8rem; font-weight: 600; color: var(--lb-muted); font-variant-numeric: tabular-nums; line-height: 1.5rem; }
        .gn-head { display: flex; align-items: center; min-height: 1.5rem; gap: .5rem; flex-wrap: wrap; }
        .gn-title { margin: 0; font-size: .98rem; font-weight: 600; line-height: 1.5rem; }
        .gn-task { font-size: .78rem; color: var(--lb-muted); }
        .gn-tools { margin-inline-start: auto; display: inline-flex; gap: .25rem; }
        .gn-tools button { padding: .2rem; border-radius: .4rem; color: var(--lb-muted); }
        .gn-tools button:hover { color: var(--lb-ink); background: var(--lb-line); }
        .gn-tools .fi-icon { width: 1rem; height: 1rem; }
        .gn-body { margin-top: .35rem; font-size: .9rem; line-height: 1.55; }
        .gn-body p { margin: .35rem 0; }
        .gn-body h3 { margin: .75rem 0 .25rem; font-size: .9rem; font-weight: 700; }
        .gn-body ul { list-style: disc; padding-left: 1.25rem; margin: .35rem 0; }
        .gn-body ol { list-style: decimal; padding-left: 1.25rem; margin: .35rem 0; }
        .gn-body blockquote { margin: .5rem 0; padding-left: .75rem; border-left: 3px solid var(--lb-line); color: var(--lb-muted); }
        .gn-body a { color: var(--primary-600); text-decoration: underline; }
        .gn-body strong { font-weight: 700; }
        .gn-body em { font-style: italic; }
        .gn-body u { text-decoration: underline; }
        .gn-body s { text-decoration: line-through; }
        .gn-files { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .6rem; }
        .gn-file { display: inline-flex; align-items: center; gap: .4rem; max-width: 100%; padding: .3rem .65rem; border-radius: .6rem; background: var(--lb-line); font-size: .8rem; color: var(--lb-ink); text-decoration: none; }
        .gn-file:hover { background: var(--primary-50); color: var(--primary-700); }
        .gn-file .fi-icon { width: 1rem; height: 1rem; flex: none; }
        .gn-file-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gn-file-size { color: var(--lb-muted); white-space: nowrap; }
        .gn-more summary { cursor: pointer; font-size: .85rem; font-weight: 600; color: var(--primary-600); margin-top: 1rem; }
        html.dark .gn-body a, html.dark .gn-more summary { color: var(--primary-400); }
        @media (max-width: 639px) { .gn-note { grid-template-columns: minmax(0, 1fr); gap: .25rem; } }
    </style>

    <div class="gc-kpis">
        <div class="gc-kpi"><div class="gc-kpi-value">{{ $openCount }}</div><div class="gc-kpi-label">Tâches ouvertes</div></div>
        <div class="gc-kpi"><div class="gc-kpi-value">{{ $doneCount }}</div><div class="gc-kpi-label">Tâches terminées dans GAP</div></div>
        @foreach (['month' => 'Temps passé ce mois-ci', 'year' => 'Temps passé cette année'] as $key => $label)
            <div class="gc-kpi">
                <div class="gc-kpi-value">{{ \App\Support\Duration::format($time[$key]['minutes'], '0 min') }}</div>
                <div class="gc-kpi-label">{{ $label }}</div>
                @if ($time[$key]['minutes'])<div class="gc-kpi-label">dont {{ \App\Support\Duration::format($time[$key]['billable'], '0 min') }} facturables</div>@endif
            </div>
        @endforeach
    </div>

    @if ($sites)
        <x-filament::section heading="Sites (Hybride Manager)" icon="heroicon-o-globe-alt" collapsible>
            <ul class="gc-sites">
                @foreach ($sites as $site)
                    <li>
                        @if (! empty($site['adresse']))<a href="{{ $site['adresse'] }}" target="_blank" rel="noopener">{{ $site['nom'] ?? $site['adresse'] }}</a>@else{{ $site['nom'] }}@endif
                        @if (($site['statut'] ?? 'active') !== 'active') <span class="gt-lead">({{ $site['statut'] === 'paused' ? 'en pause' : 'archivé' }})</span>@endif
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    @if ($record->notes)
        <x-filament::section heading="Notes" collapsible>
            <p style="white-space: pre-line; margin: 0;">{{ $record->notes }}</p>
        </x-filament::section>
    @endif

    @forelse ($groups as $group)
        <x-filament::section :heading="$group['label'].' ('.$group['tasks']->count().')'">
            <div class="gt-list-items">
                @foreach ($group['tasks'] as $task)
                    @include('filament.gap.tasks.card', ['task' => $task, 'showState' => true])
                @endforeach
            </div>
        </x-filament::section>
    @empty
        <x-filament::section><p class="gt-empty">Aucune tâche ouverte pour ce client.</p></x-filament::section>
    @endforelse

    {{-- Historique des interventions (0.7.8) : les 10 dernières notes, les plus anciennes repliées. --}}
    <x-filament::section :heading="'Historique des interventions ('.$notes->count().')'" icon="heroicon-o-document-text" id="notes">
        @if ($notes->isEmpty())
            <p class="gt-empty">Aucune note pour ce client. « Nouvelle note », en haut de la fiche, garde la trace d'une intervention et de ses documents.</p>
        @else
            <div class="gn-list">
                @foreach ($notes->take(10) as $note)
                    @include('filament.pages.client-note', ['note' => $note])
                @endforeach
            </div>
            @if ($notes->count() > 10)
                <details class="gn-more">
                    <summary>Voir les {{ $notes->count() - 10 }} notes plus anciennes</summary>
                    <div class="gn-list" style="margin-top: 1rem;">
                        @foreach ($notes->slice(10) as $note)
                            @include('filament.pages.client-note', ['note' => $note])
                        @endforeach
                    </div>
                </details>
            @endif
        @endif
    </x-filament::section>
</x-filament-panels::page>
