{{-- Onglets entre les écrans d'une rubrique (Tâches : Engagements, Liste, Kanban, Semaine, Terminées ; Réglages), sous le titre.
     0.12.0 : dans Tâches, bandeau des engagements dessous.
     Données : App\Filament\GapNavigation::tabs(). Styles .lb-section-* de public/css/gap/theme.css. --}}
@php($tabs = \App\Filament\GapNavigation::tabs())

@if ($tabs)
    <nav class="lb-section-tabs" aria-label="{{ $tabs['label'] }}">
        <div class="lb-section-track" x-data x-init="const on = $el.querySelector('[aria-current]'); if (on) $el.scrollLeft = on.offsetLeft - ($el.clientWidth - on.offsetWidth) / 2">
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
    @if ($tabs['label'] === 'Tâches')
        @include('filament.gap.tasks.commitments-banner')
    @endif
@endif
