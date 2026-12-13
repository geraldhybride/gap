<x-filament::section heading="Temps du mois et de l'année" icon="heroicon-o-chart-bar">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $timeUrl }}">Détail →</a></x-slot>
    <div class="gd-figures">
        @foreach (['Ce mois-ci' => $month, 'Cette année' => $year] as $label => $totals)
            <div>
                <div class="gd-figure-value">{{ \App\Support\Duration::format($totals['minutes'], '0 min') }}</div>
                <div class="gd-muted">{{ $label }}{{ $totals['share'] !== null ? ', '.round($totals['share'] * 100).' % facturable' : '' }}</div>
            </div>
        @endforeach
        <div>
            <div class="gd-figure-value">{{ \App\Support\Duration::format($month['billable'], '0 min') }}</div>
            <div class="gd-muted">facturable ce mois-ci</div>
        </div>
    </div>
</x-filament::section>
