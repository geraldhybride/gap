<x-filament-panels::page>
    <style>
        .gts-list { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; }
        .gts-row { display: flex; align-items: center; gap: .75rem; font-size: .95rem; cursor: pointer; }
        .gts-row input { width: 1.1rem; height: 1.1rem; accent-color: var(--primary-600); }
        .gts-capacity { display: grid; gap: .9rem 1.25rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); align-items: end; }
        .gts-capacity label { display: grid; gap: .35rem; font-size: .85rem; font-weight: 600; }
        .gts-input { width: 100%; border-radius: .6rem; border: 1px solid var(--gray-300); padding: .45rem .6rem; font: inherit; font-weight: 400; background: transparent; }
        .dark .gts-input { border-color: var(--gray-600); }
        .gts-error { color: var(--danger-600); font-size: .85rem; margin: .5rem 0 0; }
        .gts-note { font-size: .85rem; color: var(--lb-muted, var(--gray-500)); margin: 0 0 1rem; }
    </style>

    <x-filament::section heading="Capacité des engagements" icon="heroicon-o-flag">
        <p class="gts-note">Capacité d'un jour ouvré = heures de travail × part de production client × (1 − marge). Un jour chargé en rendez-vous de Google Agenda en garde moins. Aujourd'hui : <strong>{{ $daily }}</strong> par jour ouvré.</p>
        <form wire:submit="saveCapacity" class="gts-capacity">
            <label>Heures de travail par jour
                <input type="number" step="0.5" min="1" max="14" wire:model="hoursPerDay" class="gts-input">
            </label>
            <label>Part de production client (%)
                <input type="number" min="5" max="100" wire:model="productionShare" class="gts-input">
            </label>
            <label>Marge pour l'imprévu et le support (%)
                <input type="number" min="0" max="80" wire:model="margin" class="gts-input">
            </label>
            <div><x-filament::button type="submit">Enregistrer</x-filament::button></div>
        </form>
        @error('hoursPerDay')<p class="gts-error">{{ $message }}</p>@enderror
        @error('productionShare')<p class="gts-error">{{ $message }}</p>@enderror
        @error('margin')<p class="gts-error">{{ $message }}</p>@enderror

        <label class="gts-row" style="margin-top: 1rem">
            <input type="checkbox" @checked($calibrate) wire:click="toggleCalibration">
            <span>Corriger mes estimations avec mon temps réel</span>
        </label>
        <p class="gts-note">
            @if ($estimates['ratio'] === null)
                Pas encore assez de tâches terminées avec un temps prévu ({{ $estimates['tasks'] }} sur les 180 derniers jours, {{ $minTasks }} au moins) : aucune correction pour l'instant.
            @else
                Sur {{ $estimates['tasks'] }} tâches terminées en 180 jours, le temps réel fait {{ round($estimates['ratio'] * 100) }} % du temps prévu.
                @if ($factor > 1)
                    Le reste à faire des engagements est multiplié par {{ str_replace('.', ',', (string) $factor) }}.
                @elseif ($calibrate)
                    Vous tenez vos estimations : aucune correction (elle ne descend jamais sous le temps prévu).
                @else
                    Correction coupée : le temps prévu est pris tel quel.
                @endif
            @endif
        </p>
    </x-filament::section>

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
