{{-- Carte d'une tâche (kanban, semaine, terminées, fiche client) : un clic ouvre la fiche ; ▶ démarre le chrono,
     ⏱ saisit du temps, ✓ termine, ⧉ duplique, 🗑 supprime (après confirmation) ; glisser la déplace (kanban, semaine ;
     dans la semaine, Ctrl ou Alt au dépôt = copie). Chrono ouvert (0.10.2) : carte marquée, durée qui avance, ⏸ / ▶ et ⏹.
     $sortable (kanban) : trait d'insertion avant la carte pendant un glisser (variables Alpine before / over du tableau).
     0.10.7 : nom sur toute la largeur, puis un pied avec les infos et la rangée de boutons ; le bouton du nom couvre
     toute la carte (::after), seuls les boutons passent au-dessus. 0.10.8 : $hideDay (jours de la Semaine) = heure seule,
     la date étant celle de la colonne. 0.11.0 : « BC n° » = bon de commande lié. 0.12.0 : drapeau = engagement (compte
     à rebours, couleur du niveau, liseré rouge si intenable ou dépassé). 0.12.8 : nom sans le préfixe « Client > »
     (Task::cardName), temps prévu seul tant que rien n'est saisi, boutons au survol (styles.blade.php).
     0.13.0 : $detachable (page d'un projet) = bouton « Retirer du projet » ; 0.16.0 : $detachFrom = « de l'objectif ».
     0.16.5 : pictos « résumé » et « notes liées » (relation notes chargée avec les cartes).
     0.13.1 : nom du projet, discret (pas sur la page du projet elle-même). --}}
@php($timer = $task->openTimer)
@php($commit = $task->commitment())
{{-- Promis aujourd'hui et encore faisable : ambre plein ; intenable ou dépassé reste rouge. --}}
@php($badge = $commit ? \App\Services\Commitments\CommitmentPlanner::badge($commit) : null)
<article wire:key="task-{{ $task->id }}" data-task="{{ $task->id }}"
         @class(['gt-card', 'gt-card-late' => $task->isLate(), 'gt-card-done' => ! $task->state->isOpen(), 'gt-card-active' => $task->state === \App\Enums\TaskState::InProgress, 'gt-card-timer' => $timer, 'gt-card-timer-paused' => $timer?->isPaused(), 'gt-card-commit-alert' => $commit && $commit['level']->isAlert(), 'gt-card-commit-today' => $badge === 'today', 'gt-card-commit-tight' => $badge === 'tight'])
         @if ($sortable ?? false) x-bind:class="{ 'gt-card-drop-before': over && before === {{ $task->id }} }" @endif
         @if ($draggable ?? false) draggable="true" x-on:dragstart="dragging = {{ $task->id }}; $event.dataTransfer.effectAllowed = 'copyMove'; $event.dataTransfer.setData('text/plain', '{{ $task->id }}')" x-on:dragend="dragging = null" @endif>
    <button type="button" class="gt-card-main" wire:click="mountAction('editTask', { task: {{ $task->id }} })" title="{{ $task->name }}">
        <span class="gt-card-name">{{ $task->cardName() }}</span>
    </button>
    <div class="gt-card-foot">
        <span class="gt-card-meta">
            @if ($commit)
                <span class="gt-card-promise gt-promise-{{ $badge }}"
                      title="Promis au client le {{ $task->promised_on->format('d/m/Y') }} · {{ $commit['level']->getLabel() }} · reste à faire {{ \App\Support\Duration::format($commit['remaining'], '0 min') }} · {{ $commit['start_late'] ? 'aurait déjà dû commencer' : 'à commencer au plus tard le '.$commit['latest_start']->format('d/m') }}">
                    <x-filament::icon icon="heroicon-m-flag" /> {{ \App\Services\Commitments\CommitmentPlanner::countdown($commit['days_left']) }}
                </span>
            @endif
            @if ($task->client)<span class="gt-card-client">{{ $task->client->name }}</span>@endif
            @php($due = ($hideDay ?? false) ? $task->dueTimeLabel() : $task->dueLabel())
            @if ($due)<span class="gt-card-due">{{ $due }}</span>@endif
            @if ($task->calendar_event_id)
                <span class="gt-card-cal" title="Créneau dans Google Agenda"><x-filament::icon icon="heroicon-m-calendar" /> {{ \App\Support\Duration::format($task->calendar_minutes ?: 60) }}</span>
            @elseif ($task->calendar_wanted)
                <span class="gt-card-cal gt-card-cal-wait" title="Créneau demandé : en attente d'envoi, ou échéance sans heure"><x-filament::icon icon="heroicon-m-calendar" /> en attente</span>
            @endif
            @if (($showState ?? false))<x-filament::badge size="sm" :color="$task->state->getColor()">{{ $task->state->getLabel() }}</x-filament::badge>@endif
            @if ($task->type)<span class="gt-card-type">{{ $task->type->label }}</span>@endif
            @if ($task->hmOrder)<span class="gt-card-order" title="Bon de commande : {{ $task->hmOrder->choiceLabel() }}">BC {{ $task->hmOrder->number ?: $task->hmOrder->id }}</span>@endif
            @if ($task->project && (! ($detachable ?? false) || isset($detachFrom)))<span class="gt-card-project" title="Projet : {{ $task->project->name }}">{{ $task->project->name }}</span>@endif
            @if ($timer)
                <span class="gt-card-chrono" title="{{ $timer->isPaused() ? 'Chrono en pause' : 'Chrono en marche depuis '.$timer->started_at->timezone(config('app.timezone'))->format('H:i') }}"
                      @unless ($timer->isPaused())
                          x-data="{ s: {{ $timer->activeSeconds() }}, t0: Date.now(), now: Date.now(), i: null,
                                    init() { this.i = setInterval(() => this.now = Date.now(), 20000) }, destroy() { clearInterval(this.i) },
                                    get label() { const m = Math.floor((this.s + (this.now - this.t0) / 1000) / 60); return m < 60 ? m + ' min' : Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0') } }"
                      @endunless>
                    <span class="gt-card-chrono-dot" aria-hidden="true"></span>
                    {{ $timer->isPaused() ? 'En pause' : 'Chrono' }}
                    <span @unless ($timer->isPaused()) x-text="label" @endunless>{{ \App\Support\Duration::format($timer->elapsedMinutes()) }}</span>
                </span>
            @endif
            @if ($task->planned_minutes && $task->state->isOpen() && ! $task->time_entries_sum_minutes)
                <span class="gt-card-tt" title="Temps prévu (rien de saisi)">⏱ {{ \App\Support\Duration::format($task->planned_minutes) }}</span>
            @elseif ($task->planned_minutes && $task->state->isOpen())
                <span @class(['gt-card-tt', 'gt-card-tt-over' => (int) $task->time_entries_sum_minutes > $task->planned_minutes]) title="Temps réalisé / temps prévu">⏱ {{ \App\Support\Duration::format((int) $task->time_entries_sum_minutes) }} / {{ \App\Support\Duration::format($task->planned_minutes) }}</span>
            @elseif ($task->time_entries_sum_minutes)
                <span class="gt-card-tt" title="Temps réalisé">⏱ {{ \App\Support\Duration::format((int) $task->time_entries_sum_minutes) }}</span>
            @endif
        </span>
    <span class="gt-card-tools">
        {{-- 0.16.5 : résumé rempli, notes liées : au survol comme les boutons, à leur gauche ; le texte est dans l'infobulle. --}}
        @if (filled(trim((string) $task->summary)))
            <button type="button" class="gt-card-btn gt-card-info" title="Résumé : {{ \Illuminate\Support\Str::limit(trim($task->summary), 400) }}" aria-label="Lire le résumé de « {{ $task->name }} »"
                    wire:click="mountAction('editTask', { task: {{ $task->id }} })">
                <x-filament::icon icon="heroicon-m-document-text" />
            </button>
        @endif
        @if ($task->notes->count() === 1)
            <a class="gt-card-btn gt-card-info" title="Note liée : {{ $task->notes->first()->title }}" aria-label="Ouvrir la note « {{ $task->notes->first()->title }} »" draggable="false"
               href="{{ \App\Filament\Resources\ClientNotes\ClientNoteResource::getUrl('edit', ['record' => $task->notes->first()]) }}">
                <x-filament::icon icon="heroicon-m-pencil-square" />
            </a>
        @elseif ($task->notes->isNotEmpty())
            <button type="button" class="gt-card-btn gt-card-info" title="{{ $task->notes->count() }} notes liées : {{ $task->notes->pluck('title')->implode(' · ') }}" aria-label="Voir les {{ $task->notes->count() }} notes liées à « {{ $task->name }} »"
                    wire:click="mountAction('editTask', { task: {{ $task->id }} })">
                <x-filament::icon icon="heroicon-m-pencil-square" /><span class="gt-card-info-count">{{ $task->notes->count() }}</span>
            </button>
        @endif
        @if ($timer)
            <button type="button" class="gt-card-btn gt-card-timer-btn" title="{{ $timer->isPaused() ? 'Reprendre le chrono' : 'Mettre le chrono en pause' }}"
                    aria-label="{{ $timer->isPaused() ? 'Reprendre' : 'Mettre en pause' }} le chrono de « {{ $task->name }} »"
                    wire:click="toggleTimer({{ $task->id }})">
                <x-filament::icon :icon="$timer->isPaused() ? 'heroicon-m-play' : 'heroicon-m-pause'" />
            </button>
            <button type="button" class="gt-card-btn gt-card-timer-btn" title="Arrêter le chrono" aria-label="Arrêter le chrono de « {{ $task->name }} »"
                    wire:click="$dispatch('gap-timer-stop', { entry: {{ $timer->id }} })">
                <x-filament::icon icon="heroicon-m-stop" />
            </button>
        @endif
        @if ($task->state->isOpen())
            @unless ($timer)
                <button type="button" class="gt-card-btn" title="Démarrer le chrono" aria-label="Démarrer le chrono sur « {{ $task->name }} »"
                        wire:click="startTimer({{ $task->id }})">
                    <x-filament::icon icon="heroicon-m-play" />
                </button>
            @endunless
            <button type="button" class="gt-card-btn" title="Saisir du temps" aria-label="Saisir du temps sur « {{ $task->name }} »"
                    wire:click="mountAction('logTime', { task: {{ $task->id }} })">
                <x-filament::icon icon="heroicon-m-clock" />
            </button>
            <button type="button" class="gt-card-btn gt-card-done-btn" title="Terminer" aria-label="Terminer « {{ $task->name }} »"
                    wire:click="finishTask({{ $task->id }})">
                <x-filament::icon icon="heroicon-m-check" />
            </button>
        @endif
        <button type="button" class="gt-card-btn" title="Dupliquer" aria-label="Dupliquer « {{ $task->name }} »"
                wire:click="duplicateTask({{ $task->id }})" wire:loading.attr="disabled" wire:target="duplicateTask({{ $task->id }})">
            <x-filament::icon icon="heroicon-m-document-duplicate" />
        </button>
        @if ($detachable ?? false)
            <button type="button" class="gt-card-btn" title="Retirer {{ $detachFrom ?? 'du projet' }}" aria-label="Retirer « {{ $task->name }} » {{ $detachFrom ?? 'du projet' }}"
                    wire:click="detachTask({{ $task->id }})">
                <x-filament::icon icon="heroicon-m-link-slash" />
            </button>
        @endif
        <button type="button" class="gt-card-btn gt-card-delete-btn" title="Supprimer" aria-label="Supprimer « {{ $task->name }} »"
                wire:click="mountAction('deleteTask', { task: {{ $task->id }} })">
            <x-filament::icon icon="heroicon-m-trash" />
        </button>
    </span>
    </div>
</article>
