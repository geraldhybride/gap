{{-- Carte d'une tâche (kanban, semaine, terminées, fiche client) : un clic ouvre la fiche ; ▶ démarre le chrono,
     ⏱ saisit du temps, ✓ termine, ⧉ duplique, 🗑 supprime (après confirmation) ; glisser la déplace (kanban, semaine ;
     dans la semaine, Ctrl ou Alt au dépôt = copie). --}}
<article wire:key="task-{{ $task->id }}" @class(['gt-card', 'gt-card-late' => $task->isLate(), 'gt-card-done' => ! $task->state->isOpen()])
         @if ($draggable ?? false) draggable="true" x-on:dragstart="dragging = {{ $task->id }}; $event.dataTransfer.effectAllowed = 'copyMove'; $event.dataTransfer.setData('text/plain', '{{ $task->id }}')" x-on:dragend="dragging = null" @endif>
    <button type="button" class="gt-card-main" wire:click="mountAction('editTask', { task: {{ $task->id }} })">
        <span class="gt-card-name">{{ $task->name }}</span>
        <span class="gt-card-meta">
            @if ($task->client)<span class="gt-card-client">{{ $task->client->name }}</span>@endif
            @if ($task->dueLabel())<span class="gt-card-due">{{ $task->dueLabel() }}</span>@endif
            @if ($task->calendar_event_id)
                <span class="gt-card-cal" title="Créneau dans Google Agenda"><x-filament::icon icon="heroicon-m-calendar" /> {{ \App\Support\Duration::format($task->calendar_minutes ?: 60) }}</span>
            @elseif ($task->calendar_wanted)
                <span class="gt-card-cal gt-card-cal-wait" title="Créneau demandé : en attente d'envoi, ou échéance sans heure"><x-filament::icon icon="heroicon-m-calendar" /> en attente</span>
            @endif
            @if (($showState ?? false))<x-filament::badge size="sm" :color="$task->state->getColor()">{{ $task->state->getLabel() }}</x-filament::badge>@endif
            @if ($task->type)<span class="gt-card-type">{{ $task->type->label }}</span>@endif
            @if ($task->planned_minutes)
                <span @class(['gt-card-tt', 'gt-card-tt-over' => (int) $task->time_entries_sum_minutes > $task->planned_minutes]) title="Temps réalisé / temps prévu">⏱ {{ \App\Support\Duration::format((int) $task->time_entries_sum_minutes) }} / {{ \App\Support\Duration::format($task->planned_minutes) }}</span>
            @elseif ($task->time_entries_sum_minutes)
                <span class="gt-card-tt" title="Temps réalisé">⏱ {{ \App\Support\Duration::format((int) $task->time_entries_sum_minutes) }}</span>
            @endif
        </span>
    </button>
    <span class="gt-card-tools">
        @if ($task->state->isOpen())
            <button type="button" class="gt-card-btn" title="Démarrer le chrono" aria-label="Démarrer le chrono sur « {{ $task->name }} »"
                    wire:click="startTimer({{ $task->id }})">
                <x-filament::icon icon="heroicon-m-play" />
            </button>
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
        <button type="button" class="gt-card-btn gt-card-delete-btn" title="Supprimer" aria-label="Supprimer « {{ $task->name }} »"
                wire:click="mountAction('deleteTask', { task: {{ $task->id }} })">
            <x-filament::icon icon="heroicon-m-trash" />
        </button>
    </span>
</article>
