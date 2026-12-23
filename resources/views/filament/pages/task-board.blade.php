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
        @if ($projects)
            <select wire:model.live="projectId" class="gt-select" aria-label="Projet" wire:key="projets-{{ $clientId ?? 'tous' }}">
                <option value="">Tous les projets</option>
                @foreach ($projects as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        @endif
        @if ($objectives)
            <select wire:model.live="objectiveId" class="gt-select" aria-label="Objectif">
                <option value="">Tous les objectifs</option>
                @foreach ($objectives as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        @endif
    </div>

    @include('filament.gap.tasks.sortable')
    <div class="gt-board" x-data="gapSortable()" x-on:dragend.window="reset()">
        @foreach ($columns as $column)
            <section class="gt-col" wire:key="col-{{ $by }}-{{ $column['value'] }}"
                     x-on:dragover.prevent="place($event, $el, '{{ $column['value'] }}')"
                     x-on:dragleave="if (! $el.contains($event.relatedTarget)) { over = (over === '{{ $column['value'] }}' ? null : over) }"
                     x-on:drop.prevent="drop($event, $el, '{{ $column['value'] }}', 'move')"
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
