{{-- Nouveautés : l'histogramme des changements, empilé par rubrique, une barre par jour (App\Support\ChangelogStats::summary()). Variables : $title, $chart, $since. --}}

<section class="lb-card lb-changelog-chart">
    <header class="lb-card-head">
        <h2 class="lb-title">{{ $title }}</h2>
        <span class="lb-muted">
            {{ $chart['totalLabel'] }} depuis le {{ $since }}@if ($chart['busiest']) · jour le plus chargé : {{ $chart['busiest']['date'] }} ({{ $chart['busiest']['count'] }})@endif
        </span>
    </header>

    <div class="lb-day-bars" role="img" aria-label="{{ $title }}, par jour">
        @foreach ($chart['days'] as $day)
            <div class="lb-day lb-tipped" data-tip="{{ $day['tip'] }}">
                <span class="lb-day-count">{{ $day['count'] ?: '' }}</span>
                <span class="lb-day-track">
                    @if ($day['count'])
                        <span class="lb-day-stack" style="height: {{ $day['height'] }}%">
                            @foreach ($day['parts'] as $part)
                                <span class="lb-stk lb-stk-{{ $part['key'] }}" style="flex-grow: {{ $part['count'] }}"></span>
                            @endforeach
                        </span>
                    @endif
                </span>
                <span class="lb-day-label">
                    @if ($day['tick'])
                        <span>{{ $day['day'] }}</span>
                        <span class="lb-day-month">{{ $day['month'] }}</span>
                    @endif
                </span>
            </div>
        @endforeach
    </div>

    <div class="lb-legend">
        @foreach ($chart['legend'] as $item)
            <span @if ($item['hint']) title="{{ $item['hint'] }}" @endif>
                <i class="lb-legend-swatch lb-stk-{{ $item['key'] }}"></i>{{ $item['label'] }} · {{ $item['count'] }}
            </span>
        @endforeach
    </div>
</section>
