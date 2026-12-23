<x-filament-panels::page>
    @include('filament.gap.tasks.styles')
    <style>
        .gc-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
        .gc-kpi { background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; }
        .gc-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gc-kpi-label { font-size: .8rem; color: var(--lb-muted); }
        .gc-sites { list-style: none; margin: 0; padding: 0; display: grid; gap: .35rem; font-size: .9rem; }
        .gp-list { list-style: none; margin: 0; padding: 0; display: grid; gap: .5rem; }
        .gp-row { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; font-size: .9rem; }
        .gp-row a { font-weight: 600; }
        .gp-row a:hover { color: var(--primary-600); text-decoration: underline; }
        .gp-row.is-done a { font-weight: 400; color: var(--lb-muted); }
        .gp-late { color: var(--danger-600); font-weight: 600; }
        .gc-sites a { color: var(--primary-600); }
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

    {{-- Projets du client (0.13.1) : ouverts d'abord. --}}
    @if ($projects->isNotEmpty())
        <x-filament::section :heading="'Projets ('.$projects->count().')'" icon="heroicon-o-folder" collapsible>
            <ul class="gp-list">
                @foreach ($projects as $project)
                    <li @class(['gp-row', 'is-done' => ! $project->status->isOpen()])>
                        <a href="{{ \App\Filament\Resources\Projects\ProjectResource::getUrl('view', ['record' => $project]) }}">{{ $project->name }}</a>
                        <x-filament::badge size="sm" :color="$project->status->getColor()">{{ $project->status->getLabel() }}</x-filament::badge>
                        <span class="gt-lead">{{ $project->progressLabel() ? 'Tâches terminées : '.$project->progressLabel() : 'Aucune tâche' }}</span>
                        <span class="gt-lead">{{ \App\Support\Duration::format((int) $project->time_entries_sum_minutes, '0 min') }} passées</span>
                        @if ($project->ends_on)<span @class(['gt-lead', 'gp-late' => $project->isLate()])>fin prévue le {{ $project->ends_on->format('d/m/Y') }}</span>@endif
                    </li>
                @endforeach
            </ul>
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
