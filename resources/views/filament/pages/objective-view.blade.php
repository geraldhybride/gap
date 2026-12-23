{{-- Page d'un objectif (0.16.0) : chiffres, projets liés, tâches ouvertes par client, terminées repliées. --}}
<x-filament-panels::page>
    @include('filament.gap.tasks.styles')
    <style>
        .gc-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
        .gc-kpi { background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; }
        .gc-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gc-kpi-label { font-size: .8rem; color: var(--lb-muted); }
        .gp-bar { height: .4rem; margin-top: .5rem; border-radius: 999px; background: var(--gray-200); overflow: hidden; }
        html.dark .gp-bar { background: var(--gray-700); }
        .gp-bar span { display: block; height: 100%; border-radius: inherit; background: var(--primary-600); }
        .gp-over { color: var(--danger-600); }
        .go-projects { list-style: none; margin: 0; padding: 0; }
        .go-projects li { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; padding: .6rem 0; }
        .go-projects li + li { border-top: 1px solid var(--gray-200); }
        html.dark .go-projects li + li { border-color: var(--gray-700); }
        .go-projects a { font-weight: 600; }
        .go-projects a:hover { text-decoration: underline; }
        .go-muted { font-size: .85rem; color: var(--lb-muted); }
        .go-projects .go-detach { margin-left: auto; }
        .go-client { margin: 1.25rem 0 .5rem; font-size: .9rem; font-weight: 600; }
        .go-client:first-child { margin-top: 0; }
    </style>

    <div class="gc-kpis">
        <div class="gc-kpi">
            <div class="gc-kpi-value">{{ $percent === null ? '—' : $percent.' %' }}</div>
            <div class="gc-kpi-label">Avancement : {{ $done->count() }} sur {{ $total }} {{ $total > 1 ? 'tâches terminées' : 'tâche terminée' }}</div>
            <div class="gp-bar" aria-hidden="true"><span style="width: {{ $percent ?? 0 }}%"></span></div>
        </div>
        <div class="gc-kpi"><div class="gc-kpi-value">{{ $openCount }}</div><div class="gc-kpi-label">Tâches ouvertes</div></div>
        <div class="gc-kpi">
            <div @class(['gc-kpi-value', 'gp-over' => $planned > 0 && $spent > $planned])>{{ \App\Support\Duration::format($spent, '0 min') }}</div>
            <div class="gc-kpi-label">Temps passé{{ $planned ? ', sur '.\App\Support\Duration::format($planned).' prévues' : ' (aucun temps prévu)' }}</div>
        </div>
        <div class="gc-kpi"><div class="gc-kpi-value">{{ $projects->count() }}</div><div class="gc-kpi-label">Projets</div></div>
    </div>

    @if (filled($record->outcome) || filled($record->description))
        <x-filament::section heading="Résultat attendu" collapsible>
            @if (filled($record->outcome))<p style="margin: 0; font-weight: 600;">{{ $record->outcome }}</p>@endif
            @if (filled($record->description))<p style="white-space: pre-line; margin: {{ filled($record->outcome) ? '.75rem' : '0' }} 0 0;">{{ $record->description }}</p>@endif
        </x-filament::section>
    @endif

    <x-filament::section :heading="'Projets ('.$projects->count().')'" icon="heroicon-o-folder">
        @if ($projects->isEmpty())
            <p class="gt-empty">Aucun projet. « Rattacher » en ajoute un, avec toutes ses tâches.</p>
        @else
            <ul class="go-projects">
                @foreach ($projects as $project)
                    <li wire:key="project-{{ $project->id }}">
                        <a href="{{ \App\Filament\Resources\Projects\ProjectResource::getUrl('view', ['record' => $project]) }}">{{ $project->name }}</a>
                        <span class="go-muted">{{ $project->client->name }}</span>
                        <x-filament::badge size="sm" :color="$project->status->getColor()">{{ $project->status->getLabel() }}</x-filament::badge>
                        <span class="go-muted">{{ $project->progressLabel() ?? 'Aucune tâche' }}</span>
                        <x-filament::icon-button class="go-detach" icon="heroicon-m-link-slash" color="gray" size="sm" wire:click="detachProject({{ $project->id }})"
                            label="Retirer « {{ $project->name }} » de l'objectif" tooltip="Retirer de l'objectif" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    <x-filament::section :heading="'Tâches ouvertes ('.$openCount.')'" icon="heroicon-o-clipboard-document-check">
        @forelse ($groups as $client => $tasks)
            <h3 class="go-client">{{ $client }} <span class="go-muted">({{ $tasks->count() }})</span></h3>
            <div class="gt-list-items">
                @foreach ($tasks as $task)
                    @include('filament.gap.tasks.card', ['task' => $task, 'showState' => true, 'detachable' => $task->objective_id === $record->id && ! $task->project?->objective_id, 'detachFrom' => 'de l\'objectif'])
                @endforeach
            </div>
        @empty
            <p class="gt-empty">Aucune tâche ouverte pour cet objectif.</p>
        @endforelse
        @if ($done->isNotEmpty())
            <details class="gt-done-fold" style="margin-top: 1rem;" wire:ignore.self>
                <summary><x-filament::icon icon="heroicon-m-check" /> {{ $done->count() }} {{ $done->count() > 1 ? 'terminées' : 'terminée' }}</summary>
                <div class="gt-list-items">
                    @foreach ($done as $task)
                        @include('filament.gap.tasks.card', ['task' => $task, 'detachable' => $task->objective_id === $record->id && ! $task->project?->objective_id, 'detachFrom' => 'de l\'objectif'])
                    @endforeach
                </div>
            </details>
        @endif
    </x-filament::section>
</x-filament-panels::page>
