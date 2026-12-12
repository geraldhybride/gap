{{-- Onglets entre les écrans d'une rubrique (Tâches : Liste, Kanban, Semaine, Terminées ; Réglages), sous le titre.
     Données : App\Filament\GapNavigation::tabs(). Styles .lb-section-* de public/css/gap/theme.css. --}}
@php($tabs = \App\Filament\GapNavigation::tabs())

@if ($tabs)
    <nav class="lb-section-tabs" aria-label="{{ $tabs['label'] }}">
        <div class="lb-section-track">
            @foreach ($tabs['items'] as $item)
                <a href="{{ $item['url'] }}" @class(['lb-section-tab', 'lb-section-tab-on' => $item['active']])
                   @if ($item['active']) aria-current="page" @endif>
                    @if ($item['icon'])
                        <x-filament::icon :icon="$item['icon']" />
                    @endif
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>
@endif
