{{-- Chronos ouverts (App\Livewire\RunningTimer), barre du haut. Temps compté par le navigateur à partir des secondes
     de travail lues au dernier rendu (relu toutes les 30 secondes). --}}
<div class="gt-timer-wrap" wire:poll.30s.visible x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
    @php
        $clock = fn ($e) => "{ base: {$e->activeSeconds()}, run: ".($e->isPaused() ? 'false' : 'true').", t0: Date.now(), now: Date.now(), t: null,
            init() { this.t = setInterval(() => this.now = Date.now(), 1000) }, destroy() { clearInterval(this.t) },
            get text() { const s = this.base + (this.run ? Math.max(0, Math.floor((this.now - this.t0) / 1000)) : 0); const h = Math.floor(s / 3600); const m = Math.floor(s % 3600 / 60); const r = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(r).padStart(2, '0'); } }";
        $name = fn ($e) => $e->task?->name ?? $e->client?->name ?? 'Chrono';
    @endphp
    @if ($primary)
        <div @class(['gt-timer', 'gt-timer-forgotten' => $primary->isForgotten(), 'gt-timer-paused' => $primary->isPaused()])
             title="{{ $primary->isForgotten() ? 'Chrono oublié ? ' : '' }}{{ $primary->isPaused() ? 'En pause : ' : '' }}{{ $primary->label() }}">
            <span class="gt-timer-dot" aria-hidden="true"></span>
            <span class="gt-timer-name">{{ \Illuminate\Support\Str::limit($name($primary), 28) }}</span>
            <span class="gt-timer-time" wire:key="gt-clock-{{ $primary->id }}-{{ $primary->activeSeconds() }}-{{ (int) $primary->isPaused() }}" x-data="{{ $clock($primary) }}" x-text="text"></span>
            @if ($primary->isPaused())
                <button type="button" class="gt-timer-stop" wire:click="resume({{ $primary->id }})" title="Reprendre" aria-label="Reprendre le chrono"><x-filament::icon icon="heroicon-s-play" /></button>
            @else
                <button type="button" class="gt-timer-stop" wire:click="pause({{ $primary->id }})" title="Mettre en pause" aria-label="Mettre le chrono en pause"><x-filament::icon icon="heroicon-s-pause" /></button>
            @endif
            <button type="button" class="gt-timer-stop" wire:click="stop({{ $primary->id }})" title="Arrêter le chrono" aria-label="Arrêter le chrono"><x-filament::icon icon="heroicon-s-stop" /></button>
            @if ($entries->count() > 1)
                <button type="button" class="gt-timer-more" x-on:click="open = ! open" x-bind:aria-expanded="open" title="Tous les chronos ouverts" aria-label="Voir les {{ $entries->count() }} chronos ouverts">+{{ $entries->count() - 1 }}</button>
            @endif
        </div>

        @if ($entries->count() > 1)
            <div class="gt-timer-panel" x-show="open" x-cloak x-transition.opacity>
                <div class="gt-timer-panel-head">{{ $entries->count() }} chronos ouverts</div>
                @foreach ($entries as $e)
                    <div @class(['gt-timer-row', 'gt-timer-forgotten' => $e->isForgotten(), 'gt-timer-paused' => $e->isPaused()]) wire:key="gt-row-{{ $e->id }}">
                        <span class="gt-timer-dot" aria-hidden="true"></span>
                        <span class="gt-timer-row-name">
                            <span>{{ $name($e) }}</span>
                            <small>{{ $e->task && $e->client ? $e->client->name.' · ' : '' }}{{ $e->isPaused() ? 'en pause' : 'en marche' }}{{ $e->isForgotten() ? ' · oublié ?' : '' }}</small>
                        </span>
                        <span class="gt-timer-time" wire:key="gt-rclock-{{ $e->id }}-{{ $e->activeSeconds() }}-{{ (int) $e->isPaused() }}" x-data="{{ $clock($e) }}" x-text="text"></span>
                        @if ($e->isPaused())
                            <button type="button" class="gt-timer-stop" wire:click="resume({{ $e->id }})" title="Reprendre" aria-label="Reprendre {{ $name($e) }}"><x-filament::icon icon="heroicon-s-play" /></button>
                        @else
                            <button type="button" class="gt-timer-stop" wire:click="pause({{ $e->id }})" title="Mettre en pause" aria-label="Mettre en pause {{ $name($e) }}"><x-filament::icon icon="heroicon-s-pause" /></button>
                        @endif
                        <button type="button" class="gt-timer-stop" wire:click="stop({{ $e->id }})" title="Arrêter" aria-label="Arrêter {{ $name($e) }}"><x-filament::icon icon="heroicon-s-stop" /></button>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
    <x-filament-actions::modals />
</div>
