{{-- Statistiques (0.17.0) : vue commune à tous les onglets (App\Filament\Pages\Stats), chiffres clés puis blocs du rapport
     (App\Services\Stats\Report). Styles .gs-* de public/css/gap/theme.css. --}}
<x-filament-panels::page>
    @include('filament.gap.tasks.styles')
    <div class="gt-toolbar">
        <div class="gt-switch" role="group" aria-label="Période">
            @foreach (\App\Services\Stats\Period::UNITS as $value => $label)
                <button type="button" wire:click="$set('unit', '{{ $value }}')" @class(['gt-switch-on' => $period->unit === $value]) aria-pressed="{{ $period->unit === $value ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div class="gt-switch" role="group" aria-label="Navigation">
            <button type="button" wire:click="shift(-1)" aria-label="Période précédente">←</button>
            <button type="button" wire:click="today" @class(['gt-switch-on' => $period->isCurrent()])>En cours</button>
            <button type="button" wire:click="shift(1)" aria-label="Période suivante" @disabled($period->isCurrent())>→</button>
        </div>
        @if ($report::COMPARES)<span class="gs-muted">
            @if ($report->comparable()) Écarts : avec {{ $period->comparison() }}. @else Pas encore d'écart : la période précédente n'est pas couverte par les données. @endif
        </span>@endif
    </div>

    @if ($notice = $report->notice())
        <p class="gs-notice">{{ $notice }}</p>
    @endif

    <div class="gs-kpis">
        @foreach ($kpis as $kpi)
            <{{ $kpi['url'] ? 'a' : 'div' }} @if ($kpi['url']) href="{{ $kpi['url'] }}" @endif class="gs-kpi" @if ($kpi['help']) title="{{ $kpi['help'] }}" @endif>
                <span class="gs-kpi-label">{{ $kpi['label'] }}</span>
                <span class="gs-kpi-line">
                    <span @class(['gs-kpi-value', 'is-alert' => $kpi['alert']])>{{ $kpi['value'] }}</span>
                    @if ($kpi['delta'])<span class="gs-delta gs-delta-{{ $kpi['delta']['tone'] }}" title="Écart avec {{ $period->comparison() }}">{{ $kpi['delta']['text'] }}</span>@endif
                </span>
                @if ($kpi['sub'])<span class="gs-muted">{{ $kpi['sub'] }}</span>@endif
            </{{ $kpi['url'] ? 'a' : 'div' }}>
        @endforeach
    </div>

    <div class="gs-blocks">
        @foreach ($blocks as $block)
            <x-filament::section :heading="$block['title']" :description="$block['description']" @class(['gs-block-full' => $block['full'] ?? false])>
                @if ($block['rows'] === [])
                    <p class="gt-empty">{{ $block['empty'] }}</p>
                @elseif ($block['type'] === 'bars')
                    @if (count($block['legend']) > 1)
                        <div class="gs-legend">@foreach ($block['legend'] as [$tone, $label])<span><i class="gs-tone-{{ $tone }}"></i>{{ $label }}</span>@endforeach</div>
                    @endif
                    <div class="gs-bars">
                        @foreach ($block['rows'] as $row)
                            <div class="gs-row">
                                <span class="gs-row-label" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                <span class="gs-row-bars" aria-hidden="true">
                                    @foreach ($row['bars'] as $bar)
                                        <span class="gs-bar">@foreach ($bar as [$tone, $amount])@if ($amount > 0)<span class="gs-tone-{{ $tone }}" style="width: {{ round($amount / $block['max'] * 100, 2) }}%"></span>@endif @endforeach</span>
                                    @endforeach
                                </span>
                                <span class="gs-row-text">{{ $row['text'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="gc-scroll">
                        <table class="gs-table">
                            <thead><tr>@foreach ($block['columns'] as $column)
                                @php
                                    $sort = array_search($column[0], $block['sorts'] ?? [], true);
                                @endphp
                                <th @class(['gs-num' => $column[1] ?? false]) @if ($sort && $block['sort'] === $sort) aria-sort="{{ $sort === 'name' ? 'ascending' : 'descending' }}" @endif>
                                    @if ($sort)<button type="button" wire:click="$set('sort', '{{ $sort }}')">{{ $column[0] }}{{ $block['sort'] === $sort ? ($sort === 'name' ? ' ↑' : ' ↓') : '' }}</button>@else{{ $column[0] }}@endif
                                </th>
                            @endforeach</tr></thead>
                            <tbody>
                                @foreach ($block['rows'] as $row)
                                    <tr>
                                        @foreach ($row as $i => $cell)
                                            @php
                                                $cell = is_array($cell) ? $cell : ['text' => $cell];
                                            @endphp
                                            <td @class(['gs-num' => $block['columns'][$i][1] ?? false, 'gs-bad' => $cell['bad'] ?? false])>
                                                @if ($cell['url'] ?? null)<a href="{{ $cell['url'] }}">{{ $cell['text'] }}</a>@else{{ $cell['text'] }}@endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
