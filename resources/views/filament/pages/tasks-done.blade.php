<x-filament-panels::page>
    @include('filament.gap.tasks.styles')

    <div class="gt-toolbar">
        <div class="gt-switch" role="group" aria-label="Période">
            @foreach (\App\Filament\Pages\TasksDone::PERIODS as $value => $label)
                <button type="button" wire:click="$set('days', {{ $value }})" @class(['gt-switch-on' => $days === $value])>{{ $label }}</button>
            @endforeach
        </div>
        <span class="gt-count">{{ $total }} tâche{{ $total > 1 ? 's' : '' }} terminée{{ $total > 1 ? 's' : '' }}</span>
    </div>

    <div class="gt-list">
        @forelse ($groups as $group)
            <section>
                <h3>{{ $group['label'] }}</h3>
                <div class="gt-list-items">
                    @foreach ($group['tasks'] as $task)
                        <div>
                            @include('filament.gap.tasks.card', ['task' => $task])
                            @if ($lead = \App\Filament\Pages\TasksDone::leadTime($task))
                                <span class="gt-lead">Lead time : {{ $lead }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <x-filament::section>
                <p class="gt-empty">Aucune tâche terminée sur cette période.</p>
            </x-filament::section>
        @endforelse
    </div>
</x-filament-panels::page>
