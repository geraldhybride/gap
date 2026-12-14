<x-filament-panels::page>
    {{-- Le thème Filament n'est pas recompilé : mise en forme du Markdown avec ses variables CSS. --}}
    <style>
        .cl-body { font-size: .9375rem; line-height: 1.6; }
        .cl-body > p:first-child { color: var(--gray-500); margin-top: 0; }
        .cl-body h2 { font-size: 1.125rem; font-weight: 600; margin: 2rem 0 .5rem; padding-bottom: .375rem; border-bottom: 1px solid var(--gray-200); }
        .cl-body h2:first-of-type { margin-top: .5rem; }
        .cl-body h3 { font-size: .8125rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--primary-600); margin: 1.25rem 0 .375rem; }
        .cl-body ul { list-style: disc; padding-left: 1.25rem; margin: 0 0 .75rem; }
        .cl-body li { margin: .25rem 0; }
        .cl-body p { margin: .5rem 0; }
        .cl-body code { font-size: .8125rem; padding: .0625rem .3125rem; border-radius: .25rem; background: var(--gray-100); }
        .cl-body a { color: var(--primary-600); text-decoration: underline; }
        .dark .cl-body h2 { border-color: var(--gray-700); }
        .dark .cl-body > p:first-child { color: var(--gray-400); }
        .dark .cl-body h3, .dark .cl-body a { color: var(--primary-400); }
        .dark .cl-body code { background: var(--gray-800); }
    </style>

    @if ($stats)
        <div class="lb-changelog-charts">
            @include('filament.pages.changelog-chart', ['title' => 'Mises à jour par jour', 'chart' => $stats['updates'], 'since' => $stats['since']])
            @include('filament.pages.changelog-chart', ['title' => 'Modifications par jour', 'chart' => $stats['changes'], 'since' => $stats['since']])
        </div>
    @endif

    <x-filament::section>
        <div class="cl-body">
            {!! $html !!}
        </div>
    </x-filament::section>
</x-filament-panels::page>
