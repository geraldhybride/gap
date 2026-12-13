<x-filament::section heading="Terminées cette semaine" icon="heroicon-o-flag">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $doneUrl }}">Voir →</a></x-slot>
    <div class="gd-figures">
        <div><div class="gd-figure-value">{{ $flow['tasks'] }}</div><div class="gd-muted">tâches terminées</div></div>
        <div><div class="gd-figure-value">{{ $flow['avg_lead'] !== null ? \App\Support\Duration::format($flow['avg_lead'], '—') : '—' }}</div><div class="gd-muted">lead time moyen</div></div>
        <div><div class="gd-figure-value">{{ $flow['ratio'] !== null ? number_format($flow['ratio'] * 100, 1, ',', ' ').' %' : '—' }}</div><div class="gd-muted">touch time / lead time</div></div>
    </div>
</x-filament::section>
