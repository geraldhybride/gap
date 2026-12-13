<x-filament::section heading="Temps de la semaine par client" description="En foncé, la part facturable" icon="heroicon-o-clock">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $timeUrl }}">Détail →</a></x-slot>
    @if (! $clients)
        <p class="gd-muted gd-empty">Aucun temps saisi cette semaine.</p>
    @else
        @foreach ($clients as $row)
            <div class="gd-bar-row">
                <div class="gd-bar-head"><span>{{ $row['client']?->name ?? 'Sans client' }}</span><span class="gd-muted">{{ \App\Support\Duration::format($row['minutes'], '0 min') }}</span></div>
                <div class="gd-bar" aria-hidden="true">
                    <span class="gd-bar-all" style="width: {{ $clientsMax ? round($row['minutes'] / $clientsMax * 100, 1) : 0 }}%"></span>
                    <span class="gd-bar-bill" style="width: {{ $clientsMax ? round($row['billable'] / $clientsMax * 100, 1) : 0 }}%"></span>
                </div>
            </div>
        @endforeach
    @endif
</x-filament::section>
