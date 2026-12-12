{{-- Chrono en cours (App\Livewire\RunningTimer), barre du haut. --}}
<div class="gt-timer-wrap">
    @if ($entry)
        <div @class(['gt-timer', 'gt-timer-forgotten' => $forgotten])
             x-data="{ start: {{ $entry->started_at->getTimestamp() }}, now: Math.floor(Date.now() / 1000), t: null }"
             x-init="t = setInterval(() => now = Math.floor(Date.now() / 1000), 1000)" x-on:remove="clearInterval(t)"
             title="{{ $forgotten ? 'Chrono oublié ? ' : '' }}{{ $entry->label() }}">
            <span class="gt-timer-dot" aria-hidden="true"></span>
            <span class="gt-timer-name">{{ \Illuminate\Support\Str::limit($entry->task?->name ?? $entry->client?->name ?? 'Chrono', 28) }}</span>
            <span class="gt-timer-time" x-text="(() => { const s = Math.max(0, now - start); const h = Math.floor(s / 3600); const m = Math.floor(s % 3600 / 60); const r = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(r).padStart(2, '0'); })()"></span>
            <button type="button" class="gt-timer-stop" wire:click="stop" title="Arrêter le chrono" aria-label="Arrêter le chrono">
                <x-filament::icon icon="heroicon-s-stop" />
            </button>
        </div>
    @endif
    <x-filament-actions::modals />
</div>
