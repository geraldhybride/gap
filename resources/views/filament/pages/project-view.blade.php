{{-- Page d'un projet (0.13.0) : chiffres, engagements, tâches ouvertes, terminées repliées, notes. --}}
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
    </style>

    <div class="gc-kpis">
        <div class="gc-kpi">
            <div class="gc-kpi-value">{{ $percent === null ? '—' : $percent.' %' }}</div>
            <div class="gc-kpi-label">Avancement : {{ $done->count() }} sur {{ $open->count() + $done->count() }} {{ $open->count() + $done->count() > 1 ? 'tâches terminées' : 'tâche terminée' }}</div>
            <div class="gp-bar" aria-hidden="true"><span style="width: {{ $percent ?? 0 }}%"></span></div>
        </div>
        <div class="gc-kpi"><div class="gc-kpi-value">{{ $open->count() }}</div><div class="gc-kpi-label">Tâches ouvertes</div></div>
        <div class="gc-kpi">
            <div @class(['gc-kpi-value', 'gp-over' => $planned > 0 && $spent > $planned])>{{ \App\Support\Duration::format($spent, '0 min') }}</div>
            <div class="gc-kpi-label">Temps passé{{ $planned ? ', sur '.\App\Support\Duration::format($planned).' prévues' : ' (aucun temps prévu)' }}</div>
        </div>
        <div class="gc-kpi"><div class="gc-kpi-value">{{ $notes->count() }}</div><div class="gc-kpi-label">Notes</div></div>
    </div>

    @if (filled($record->description))
        <x-filament::section heading="Description" collapsible>
            <p style="white-space: pre-line; margin: 0;">{{ $record->description }}</p>
        </x-filament::section>
    @endif

    @if ($commitments->isNotEmpty())
        <x-filament::section heading="Prochains engagements" icon="heroicon-o-flag" collapsible>
            @include('filament.gap.tasks.commitments-table', ['items' => $commitments, 'editable' => true])
        </x-filament::section>
    @endif

    <x-filament::section :heading="'Tâches ouvertes ('.$open->count().')'" icon="heroicon-o-clipboard-document-check">
        @if ($open->isEmpty())
            <p class="gt-empty">Aucune tâche ouverte dans ce projet.</p>
        @else
            <div class="gt-list-items">
                @foreach ($open as $task)
                    @include('filament.gap.tasks.card', ['task' => $task, 'showState' => true, 'detachable' => true])
                @endforeach
            </div>
        @endif
        @if ($done->isNotEmpty())
            <details class="gt-done-fold" style="margin-top: 1rem;" wire:ignore.self>
                <summary><x-filament::icon icon="heroicon-m-check" /> {{ $done->count() }} {{ $done->count() > 1 ? 'terminées' : 'terminée' }}</summary>
                <div class="gt-list-items">
                    @foreach ($done as $task)
                        @include('filament.gap.tasks.card', ['task' => $task, 'detachable' => true])
                    @endforeach
                </div>
            </details>
        @endif
    </x-filament::section>

    {{-- Ajoutés directement au projet, sans note (0.14.0). --}}
    <x-filament::section :heading="'Liens et documents ('.$documents->count().')'" icon="heroicon-o-paper-clip" id="documents">
        <x-slot name="afterHeader">
            {{ $this->addLinkAction }}
            {{ $this->addFilesAction }}
        </x-slot>
        @if ($documents->isEmpty())
            <p class="gt-empty">Aucun lien ni document. Ajoutez une adresse web, un PDF, une image…</p>
        @else
            @include('filament.pages.project-documents')
        @endif
    </x-filament::section>

    <x-filament::section :heading="'Notes ('.$notes->count().')'" icon="heroicon-o-document-text" id="notes">
        @if ($notes->isEmpty())
            <p class="gt-empty">Aucune note dans ce projet.</p>
        @else
            <div class="gn-list">
                @foreach ($notes as $note)
                    @include('filament.pages.client-note', ['note' => $note, 'detachable' => true])
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
