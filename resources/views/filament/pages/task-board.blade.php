<x-filament-panels::page>
    @include('filament.gap.tasks.styles')

    <div class="gt-toolbar">
        <div class="gt-switch" role="group" aria-label="Colonnes">
            <button type="button" wire:click="$set('by', 'suivi')" @class(['gt-switch-on' => $by === 'suivi'])>Par suivi</button>
            <button type="button" wire:click="$set('by', 'etat')" @class(['gt-switch-on' => $by === 'etat'])>Par état</button>
        </div>
        <select wire:model.live="clientId" class="gt-select" aria-label="Client">
            <option value="">Tous les clients</option>
            @foreach ($clients as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </div>

    {{-- Glisser-déposer (0.10.2) : la carte se place avant la carte dont elle couvre la moitié haute (trait d'insertion),
         sinon en fin de colonne ; l'ordre de la colonne part au serveur avec la carte (TaskBoard::move). --}}
    <div class="gt-board" x-data="{
            dragging: null, over: null, before: null,
            cards(col) { return [...col.querySelectorAll('[data-task]')].map(c => [Number(c.dataset.task), c]).filter(([id]) => id !== this.dragging) },
            place(e, col, value) {
                this.over = value;
                const next = this.cards(col).find(([, c]) => { const r = c.getBoundingClientRect(); return e.clientY < r.top + r.height / 2 });
                this.before = next ? next[0] : 0;
            },
            drop(e, col, value) {
                const id = this.dragging;
                if (id) {
                    this.place(e, col, value);
                    const ids = this.cards(col).map(([i]) => i);
                    const at = this.before ? ids.indexOf(this.before) : -1;
                    ids.splice(at < 0 ? ids.length : at, 0, id);
                    this.$wire.move(id, value, ids);
                }
                this.dragging = null; this.over = null; this.before = null;
            },
        }" x-on:dragend.window="over = null; before = null">
        @foreach ($columns as $column)
            <section class="gt-col" wire:key="col-{{ $by }}-{{ $column['value'] }}"
                     x-on:dragover.prevent="place($event, $el, '{{ $column['value'] }}')"
                     x-on:dragleave="if (! $el.contains($event.relatedTarget)) { over = (over === '{{ $column['value'] }}' ? null : over) }"
                     x-on:drop.prevent="drop($event, $el, '{{ $column['value'] }}')"
                     x-bind:class="{ 'gt-col-over': over === '{{ $column['value'] }}', 'gt-col-drop-end': over === '{{ $column['value'] }}' && before === 0 }">
                <header class="gt-col-head">
                    <x-filament::badge :color="$column['color']">{{ $column['label'] }}</x-filament::badge>
                    <span class="gt-count">{{ $column['tasks']->count() }}</span>
                </header>
                <div class="gt-col-body">
                    @forelse ($column['tasks'] as $task)
                        @include('filament.gap.tasks.card', ['task' => $task, 'draggable' => true, 'sortable' => true])
                    @empty
                        <p class="gt-empty">Déposez une carte ici</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
