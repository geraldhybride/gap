<x-filament-panels::page>
    <style>
        .gd-steps { list-style: none; margin: 0; padding: 0; display: grid; gap: .25rem; }
        .gd-step { display: grid; grid-template-columns: 1.75rem 4rem 1fr; gap: .75rem; align-items: baseline; padding: .6rem .25rem; border-top: 1px solid var(--gray-200); }
        .gd-step:first-child { border-top: 0; }
        .dark .gd-step { border-color: var(--gray-700); }
        .gd-dot { width: .75rem; height: .75rem; border-radius: 999px; border: 2px solid var(--gray-300); justify-self: center; align-self: center; }
        .gd-done .gd-dot { background: var(--success-600); border-color: var(--success-600); }
        .gd-current .gd-dot { background: var(--primary-600); border-color: var(--primary-600); box-shadow: 0 0 0 4px var(--primary-100); }
        .gd-version { font-size: .8rem; color: var(--gray-500); font-variant-numeric: tabular-nums; }
        .gd-name { font-weight: 600; }
        .gd-text { display: block; font-size: .85rem; color: var(--gray-500); }
        .gd-next .gd-name { color: var(--gray-500); font-weight: 500; }
        .gd-badge { margin-left: .5rem; font-size: .7rem; font-weight: 600; padding: .1rem .45rem; border-radius: 999px; background: var(--primary-50); color: var(--primary-700); }
    </style>

    <x-filament::section heading="Construction de GAP" description="Huit étapes, chacune mise en ligne et validée avant la suivante." icon="heroicon-o-map">
        <ol class="gd-steps">
            @foreach ($steps as $step)
                <li class="gd-step gd-{{ $step['state'] }}">
                    <span class="gd-dot" aria-hidden="true"></span>
                    <span class="gd-version">{{ $step['version'] }}</span>
                    <span>
                        <span class="gd-name">{{ $step['name'] }}</span>
                        @if ($step['state'] === 'current')<span class="gd-badge">en cours</span>@endif
                        <span class="gd-text">{{ $step['text'] }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </x-filament::section>
</x-filament-panels::page>
