<x-filament-panels::page>
    @include('filament.gap.tasks.styles')

    <div class="gt-toolbar">
        <div class="gt-switch" role="group" aria-label="Semaine">
            <button type="button" wire:click="shift(-1)">← Précédente</button>
            <button type="button" wire:click="$set('from', null)" @class(['gt-switch-on' => $current])>Cette semaine</button>
            <button type="button" wire:click="shift(1)">Suivante →</button>
        </div>
        @unless ($calendar)
            <span class="gt-empty">Google Agenda n'est pas connecté (Réglages › Connexions).</span>
        @endunless
    </div>

    @if ($late->isNotEmpty() || $undated->isNotEmpty())
        <div class="gt-days">
            @if ($late->isNotEmpty())
                <section class="gt-col">
                    <header class="gt-day-head"><span class="gt-day-name" style="color: var(--danger-600)">En retard</span><span class="gt-count">{{ $late->count() }}</span></header>
                    <div class="gt-col-body">@foreach ($late as $task) @include('filament.gap.tasks.card', ['task' => $task]) @endforeach</div>
                </section>
            @endif
            @if ($undated->isNotEmpty())
                <section class="gt-col">
                    <header class="gt-day-head"><span class="gt-day-name">Sans date</span><span class="gt-count">{{ $undated->count() }}</span></header>
                    <div class="gt-col-body">@foreach ($undated as $task) @include('filament.gap.tasks.card', ['task' => $task]) @endforeach</div>
                </section>
            @endif
        </div>
    @endif

    <div class="gt-days">
        @foreach ($days as $day)
            <section @class(['gt-col', 'gt-day-today' => $day['today']])>
                <header class="gt-day-head">
                    <span class="gt-day-name">{{ $day['label'] }}</span>
                    <span class="gt-count">{{ $day['tasks']->count() ?: '' }}</span>
                </header>
                <div class="gt-col-body">
                    @foreach ($day['events'] as $event)
                        <a class="gt-event" href="{{ $event->html_link ?: '#' }}" target="_blank" rel="noopener" title="Ouvrir dans Google Agenda">
                            <span class="gt-event-time">{{ $event->timeLabel() }}</span>
                            <span class="gt-event-name">{{ $event->summary }}</span>
                            @if ($event->location)<span class="gt-event-place">{{ $event->location }}</span>@endif
                        </a>
                    @endforeach
                    @forelse ($day['tasks'] as $task)
                        @include('filament.gap.tasks.card', ['task' => $task])
                    @empty
                        @if ($day['events']->isEmpty())<p class="gt-empty">—</p>@endif
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
