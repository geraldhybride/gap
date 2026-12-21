<x-filament-panels::page>
    @include('filament.gap.tasks.styles')

    <div class="gt-toolbar">
        <div class="gt-switch" role="group" aria-label="Semaine">
            <button type="button" wire:click="shift(-1)" title="{{ $previous }}">← Précédente</button>
            <button type="button" wire:click="$set('from', null)" @class(['gt-switch-on' => $current])>Cette semaine</button>
            <button type="button" wire:click="shift(1)" title="{{ $next }}">Suivante →</button>
        </div>
        <span class="gt-week-range">
            <span class="gt-week-num">Semaine {{ $weekNumber }}</span>
            <span>{{ $range }}</span>
        </span>
        @unless ($calendar)
            <span class="gt-empty">Google Agenda n'est pas connecté (Réglages › Connexions).</span>
        @endunless
    </div>

    @include('filament.gap.tasks.sortable')
    <div class="gt-week" x-data="gapSortable()" x-on:dragend.window="reset()">
        <section class="gt-col gt-week-plan"
                 x-on:dragover.prevent="place($event, $el, 'plan', true)"
                 x-on:dragleave="if (! $el.contains($event.relatedTarget)) { over = (over === 'plan' ? null : over) }"
                 x-on:drop.prevent="drop($event, $el, 'plan', 'moveTo', 'copyTo')"
                 x-bind:class="{ 'gt-col-over': over === 'plan', 'gt-col-drop-end': over === 'plan' && before === 0 }">
            <header class="gt-day-head">
                <span class="gt-day-name">À planifier</span>
                <span class="gt-count">{{ $toPlan->count() ?: '' }}</span>
            </header>
            <p class="gt-hint">Glissez une tâche sur un jour pour la planifier, ou plus haut ou plus bas pour la ranger ; avec Ctrl enfoncé, une copie y est déposée.</p>
            <div class="gt-col-body">
                @forelse ($toPlan as $task)
                    @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true, 'sortable' => true])
                @empty
                    <p class="gt-empty">Rien à planifier</p>
                @endforelse
            </div>
        </section>

        <div class="gt-week-main">
            @if ($late->isNotEmpty() || $undated->isNotEmpty())
                <div class="gt-days">
                    @if ($late->isNotEmpty())
                        <section class="gt-col">
                            <header class="gt-day-head"><span class="gt-day-name" style="color: var(--danger-600)">En retard</span><span class="gt-count">{{ $late->count() }}</span></header>
                            <div class="gt-col-body">@foreach ($late as $task) @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true]) @endforeach</div>
                        </section>
                    @endif
                    @if ($undated->isNotEmpty())
                        <section class="gt-col">
                            <header class="gt-day-head"><span class="gt-day-name">Sans date</span><span class="gt-count">{{ $undated->count() }}</span></header>
                            <div class="gt-col-body">@foreach ($undated as $task) @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true]) @endforeach</div>
                        </section>
                    @endif
                </div>
            @endif

            <div class="gt-days gt-days-week" style="--gt-day-count: {{ count($days) }}">
                @foreach ($days as $day)
                    <section @class(['gt-col', 'gt-day-today' => $day['today']]) wire:key="day-{{ $day['date'] }}"
                             x-on:dragover.prevent="place($event, $el, '{{ $day['date'] }}', true)"
                             x-on:dragleave="if (! $el.contains($event.relatedTarget)) { over = (over === '{{ $day['date'] }}' ? null : over) }"
                             x-on:drop.prevent="drop($event, $el, '{{ $day['date'] }}', 'moveTo', 'copyTo')"
                             x-bind:class="{ 'gt-col-over': over === '{{ $day['date'] }}', 'gt-col-drop-end': over === '{{ $day['date'] }}' && before === 0 }">
                        <header class="gt-day-head">
                            <span class="gt-day-name">{{ $day['label'] }}</span>
                            <span class="gt-count">{{ $day['tasks']->count() ?: '' }}</span>
                        </header>
                        @if ($day['planned'] || $day['logged'])
                            <p class="gt-day-time">
                                <span title="Temps prévu des tâches du jour">Prévu <strong>{{ \App\Support\Duration::format($day['planned']) }}</strong></span>
                                <span title="Temps saisi ce jour-là (toutes saisies)">Saisi <strong>{{ \App\Support\Duration::format($day['logged']) }}</strong></span>
                            </p>
                        @endif
                        <div class="gt-col-body">
                            @foreach ($day['events'] as $event)
                                <a class="gt-event" href="{{ $event->html_link ?: '#' }}" target="_blank" rel="noopener" title="Ouvrir dans Google Agenda">
                                    <span class="gt-event-time">{{ $event->timeLabel() }}</span>
                                    <span class="gt-event-name">{{ $event->summary }}</span>
                                    @if ($event->location)<span class="gt-event-place">{{ $event->location }}</span>@endif
                                </a>
                            @endforeach
                            @forelse ($day['tasks'] as $task)
                                @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true, 'sortable' => true])
                            @empty
                                @if ($day['events']->isEmpty())<p class="gt-empty">—</p>@endif
                            @endforelse
                        </div>
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-panels::page>
