@php
    use App\Support\Duration;
    $pct = fn (?float $v, int $dec = 0) => $v === null ? '—' : number_format($v * 100, $dec, ',', ' ').' %';
    $max = max(1, collect($series)->max('minutes'));
@endphp
<x-filament-panels::page>
    @include('filament.gap.tasks.styles')
    <style>
        .gr-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); }
        .gr-kpi { background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; }
        .gr-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gr-kpi-label { font-size: .8rem; color: var(--lb-muted); }
        .gr-kpi-sub { font-size: .78rem; color: var(--lb-muted); margin-top: .2rem; }
        .gr-table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .gr-table th { text-align: left; font-weight: 600; font-size: .78rem; color: var(--lb-muted); padding: .4rem .5rem; border-bottom: 1px solid var(--lb-line); }
        .gr-table td { padding: .5rem; border-bottom: 1px solid var(--lb-line); }
        .gr-table .gr-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .gr-table a { color: var(--primary-600); }
        .gr-bars { display: grid; gap: .45rem; }
        .gr-bar-row { display: grid; grid-template-columns: 9rem 1fr 5.5rem; gap: .75rem; align-items: center; font-size: .85rem; }
        .gr-bar-label { text-transform: capitalize; color: var(--lb-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .gr-bar { height: .75rem; border-radius: 999px; background: color-mix(in oklab, var(--primary-500) 12%, transparent); overflow: hidden; display: flex; }
        .gr-bar-billable { background: var(--primary-600); }
        .gr-bar-other { background: var(--primary-300); }
        .gr-legend { display: flex; gap: 1rem; font-size: .78rem; color: var(--lb-muted); margin-bottom: .5rem; }
        .gr-legend i { display: inline-block; width: .7rem; height: .7rem; border-radius: 3px; margin-right: .3rem; vertical-align: -1px; }
    </style>

    <div class="gt-toolbar">
        <div class="gt-switch" role="group" aria-label="Période">
            @foreach (\App\Filament\Pages\TimeReport::UNITS as $value => $label)
                <button type="button" wire:click="$set('unit', '{{ $value }}')" @class(['gt-switch-on' => $unit === $value])>{{ $label }}</button>
            @endforeach
        </div>
        <div class="gt-switch" role="group" aria-label="Navigation">
            <button type="button" wire:click="shift(-1)" aria-label="Période précédente">←</button>
            <button type="button" wire:click="$set('day', null)" @class(['gt-switch-on' => $isCurrent])>Aujourd'hui</button>
            <button type="button" wire:click="shift(1)" aria-label="Période suivante">→</button>
        </div>
    </div>

    <div class="gr-kpis">
        <div class="gr-kpi">
            <div class="gr-kpi-value">{{ Duration::format($totals['minutes'], '0 min') }}</div>
            <div class="gr-kpi-label">Touch time</div>
            <div class="gr-kpi-sub">{{ $totals['count'] }} saisie{{ $totals['count'] > 1 ? 's' : '' }}</div>
        </div>
        <div class="gr-kpi">
            <div class="gr-kpi-value">{{ $pct($totals['share']) }}</div>
            <div class="gr-kpi-label">Part facturable</div>
            <div class="gr-kpi-sub">{{ Duration::format($totals['billable'], '0 min') }} facturables</div>
        </div>
        <div class="gr-kpi">
            <div class="gr-kpi-value">{{ $flow['tasks'] }}</div>
            <div class="gr-kpi-label">Tâches terminées</div>
            <div class="gr-kpi-sub">Lead time moyen : {{ Duration::long($flow['avg_lead']) }}</div>
        </div>
        <div class="gr-kpi" title="Temps travaillé sur les tâches terminées, rapporté à leur durée de vie (création → clôture).">
            <div class="gr-kpi-value">{{ $pct($flow['ratio'], 1) }}</div>
            <div class="gr-kpi-label">Ratio TT / LD</div>
            <div class="gr-kpi-sub">{{ Duration::format($flow['touch'], '0 min') }} sur {{ Duration::long($flow['lead'], '0 min') }}</div>
        </div>
    </div>

    <x-filament::section :heading="match ($unit) { 'annee' => 'Par mois', 'mois' => 'Par semaine', default => 'Par jour' }">
        <div class="gr-legend"><span><i class="gr-bar-billable"></i>Facturable</span><span><i class="gr-bar-other"></i>Non facturable</span></div>
        <div class="gr-bars">
            @foreach ($series as $row)
                <div class="gr-bar-row">
                    <span class="gr-bar-label">{{ $row['label'] }}</span>
                    <span class="gr-bar" role="img" aria-label="{{ Duration::format($row['minutes'], '0 min') }}, dont {{ Duration::format($row['billable'], '0 min') }} facturables">
                        <span class="gr-bar-billable" style="width: {{ round($row['billable'] / $max * 100, 2) }}%"></span>
                        <span class="gr-bar-other" style="width: {{ round(($row['minutes'] - $row['billable']) / $max * 100, 2) }}%"></span>
                    </span>
                    <span class="gr-num">{{ $row['minutes'] ? Duration::format($row['minutes']) : '' }}</span>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Par client">
        @if ($clients)
            <table class="gr-table">
                <thead><tr><th>Client</th><th class="gr-num">Touch time</th><th class="gr-num">Facturable</th><th class="gr-num">Part facturable</th><th class="gr-num">Saisies</th></tr></thead>
                <tbody>
                    @foreach ($clients as $row)
                        <tr>
                            <td>@if ($row['client'])<a href="{{ $clientUrl($row['client']) }}">{{ $row['client']->name }}</a>@else Sans client @endif</td>
                            <td class="gr-num">{{ Duration::format($row['minutes']) }}</td>
                            <td class="gr-num">{{ Duration::format($row['billable'], '—') }}</td>
                            <td class="gr-num">{{ $pct($row['share']) }}</td>
                            <td class="gr-num">{{ $row['count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="gt-empty">Aucun temps saisi sur cette période.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
