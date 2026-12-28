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
                <span class="gt-day-name">À planifier
                    <span class="gt-help" tabindex="0" title="Glissez une tâche sur un jour pour la planifier, ou plus haut ou plus bas pour la ranger ; avec Ctrl enfoncé, une copie y est déposée.">
                        <x-filament::icon icon="heroicon-m-question-mark-circle" />
                    </span>
                </span>
                <span class="gt-count">{{ $toPlan->count() ?: '' }}</span>
            </header>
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
                        @php
                            $open = $day['tasks']->filter(fn ($t) => $t->state->isOpen());
                            $done = $day['tasks']->reject(fn ($t) => $t->state->isOpen());
                            $over = $day['capacity'] !== null ? $day['clientPlanned'] - $day['capacity'] : 0;
                        @endphp
                        <header class="gt-day-head">
                            <span class="gt-day-name">{{ $day['label'] }}@if ($day['holiday']) <span class="gt-day-holiday">Férié</span>@elseif ($day['absence']) <span class="gt-day-holiday">Absent</span>@endif</span>
                            <span class="gt-count" title="Tâches à faire">{{ $open->count() ?: '' }}</span>
                        </header>
                        {{-- 0.12.8 : Prévu (toutes les tâches), Saisi (aujourd'hui et avant ; 0.16.6 : dont hors prévu), barre production client / capacité. --}}
                        @if ($day['planned'] || ($day['logged'] && ! $day['future']))
                            <p class="gt-day-time">
                                @if ($day['planned'])<span title="Temps prévu des tâches du jour">Prévu <strong>{{ \App\Support\Duration::format($day['planned']) }}</strong></span>@endif
                                @unless ($day['future'])<span title="Tout le temps saisi ce jour-là. Hors prévu : temps saisi hors des tâches de ce jour.">Saisi <strong>{{ \App\Support\Duration::format($day['logged']) }}</strong>@if ($day['loggedOutside'] && $day['loggedOutside'] === $day['logged']), hors prévu @elseif ($day['loggedOutside']), dont {{ \App\Support\Duration::format($day['loggedOutside']) }} hors prévu @endif</span>@endunless
                            </p>
                        @endif
                        @if ($day['capacity'] !== null && ! $day['holiday'] && ! $day['absence'])
                            <div @class(['gt-day-load', 'is-over' => $over > 0])
                                 title="Production client prévue ({{ \App\Support\Duration::format($day['clientPlanned'], '0 min') }}) face à la capacité {{ $day['today'] ? 'restante ' : '' }}du jour ({{ \App\Support\Duration::format($day['capacity'], '0 min') }}, Réglages › Tâches, moins le temps réservé et les rendez-vous{{ $day['today'] ? ' et le temps déjà saisi' : '' }})">
                                <span class="gt-day-load-bar"><span style="width: {{ $day['capacity'] > 0 ? min(100, round($day['clientPlanned'] / $day['capacity'] * 100)) : ($day['clientPlanned'] > 0 ? 100 : 0) }}%"></span></span>
                                <span class="gt-day-load-text">
                                    @if ($over > 0)
                                        +{{ \App\Support\Duration::format($over) }} de trop
                                    @else
                                        Client {{ \App\Support\Duration::format($day['clientPlanned'], '0') }} / {{ \App\Support\Duration::format($day['capacity'], '0') }}
                                    @endif
                                </span>
                            </div>
                        @endif
                        @if ($day['promised']->isNotEmpty())
                            @php($alert = $day['promised']->contains(fn ($i) => $i['level']->isAlert()))
                            <details @class(['gt-day-promised', 'is-alert' => $alert, 'is-today' => $day['today'] && ! $alert]) wire:ignore.self>
                                <summary title="Engagements promis au client ce jour-là">
                                    <x-filament::icon icon="heroicon-m-flag" />
                                    {{ $day['promised']->count() }} promis
                                </summary>
                                <ul>
                                    @foreach ($day['promised'] as $i)
                                        <li>{{ $i['task']->cardName() }}@if ($i['task']->client) <span class="gt-day-promised-client">({{ $i['task']->client->name }})</span>@endif</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        <div class="gt-col-body">
                            @foreach ($day['events'] as $event)
                                <a class="gt-event" href="{{ $event->html_link ?: '#' }}" target="_blank" rel="noopener" title="{{ $event->timeLabel() }} {{ $event->summary }}{{ $event->location ? ' — '.$event->location : '' }} (ouvrir dans Google Agenda)">
                                    <span class="gt-event-time">{{ $event->timeLabel() }}</span>
                                    <span class="gt-event-name">{{ $event->summary }}</span>
                                </a>
                            @endforeach
                            @foreach ($open as $task)
                                @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true, 'sortable' => true, 'hideDay' => true])
                            @endforeach
                            @if ($open->isEmpty() && $done->isEmpty() && $day['events']->isEmpty())<p class="gt-empty">—</p>@endif
                            {{-- 0.12.8 : tâches terminées repliées en une ligne, dépliées au clic. --}}
                            @if ($done->isNotEmpty())
                                <details class="gt-done-fold" wire:ignore.self>
                                    <summary>
                                        <x-filament::icon icon="heroicon-m-check" />
                                        {{ $done->count() }} terminée{{ $done->count() > 1 ? 's' : '' }}@if ($doneMinutes = (int) $done->sum('time_entries_sum_minutes')) · {{ \App\Support\Duration::format($doneMinutes) }}@endif
                                    </summary>
                                    <div class="gt-col-body">
                                        @foreach ($done as $task)
                                            @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true, 'sortable' => true, 'hideDay' => true])
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </div>
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-panels::page>
