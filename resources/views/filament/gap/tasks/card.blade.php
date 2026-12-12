{{-- Carte d'une tâche (kanban, semaine, terminées) : un clic ouvre la fiche, ✓ la termine, glisser la déplace (kanban). --}}
<article wire:key="task-{{ $task->id }}" @class(['gt-card', 'gt-card-late' => $task->isLate(), 'gt-card-done' => ! $task->state->isOpen()])
         @if ($draggable ?? false) draggable="true" x-on:dragstart="dragging = {{ $task->id }}" x-on:dragend="dragging = null" @endif>
    <button type="button" class="gt-card-main" wire:click="mountAction('editTask', { task: {{ $task->id }} })">
        <span class="gt-card-name">{{ $task->name }}</span>
        <span class="gt-card-meta">
            @if ($task->client)<span class="gt-card-client">{{ $task->client->name }}</span>@endif
            @if ($task->dueLabel())<span class="gt-card-due">{{ $task->dueLabel() }}</span>@endif
            @if (($showState ?? false))<x-filament::badge size="sm" :color="$task->state->getColor()">{{ $task->state->getLabel() }}</x-filament::badge>@endif
            @if ($task->type)<span class="gt-card-type">{{ $task->type->label }}</span>@endif
        </span>
    </button>
    @if ($task->state->isOpen())
        <button type="button" class="gt-card-done-btn" title="Terminer" aria-label="Terminer « {{ $task->name }} »"
                wire:click="finishTask({{ $task->id }})">
            <x-filament::icon icon="heroicon-m-check" />
        </button>
    @endif
</article>
