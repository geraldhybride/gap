<x-filament-panels::page>
    <style>
        .gts-list { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; }
        .gts-row { display: flex; align-items: center; gap: .75rem; font-size: .95rem; cursor: pointer; }
        .gts-row input { width: 1.1rem; height: 1.1rem; accent-color: var(--primary-600); }
        .gts-note { font-size: .85rem; color: var(--lb-muted, var(--gray-500)); margin: 0 0 1rem; }
    </style>

    <x-filament::section heading="Vue Semaine" icon="heroicon-o-calendar-days">
        <p class="gts-note">La semaine affiche du lundi au vendredi. Cochez les jours du week-end à ajouter. Une tâche prévue un jour non affiché fait tout de même apparaître ce jour-là.</p>
        <ul class="gts-list">
            @foreach ($days as $key => $day)
                <li>
                    <label class="gts-row">
                        <input type="checkbox" @checked($day['on']) wire:click="toggleWeekendDay('{{ $key }}')">
                        <span>{{ $day['label'] }}</span>
                    </label>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-panels::page>
