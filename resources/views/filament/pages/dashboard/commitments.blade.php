{{-- Carte « Engagements » de l'accueil (0.12.0) : toujours en tête (DashboardCards::PINNED). Calcul :
     App\Services\Commitments\CommitmentPlanner ($commitments). --}}
@php
    use App\Enums\CommitmentLevel;
    use App\Services\Commitments\CommitmentPlanner;
    use App\Support\Duration;

    $impossible = $commitments->count(CommitmentLevel::Impossible);
    $overdue = $commitments->count(CommitmentLevel::Overdue);
    $rows = $commitments->sorted()->take(6);
    $startToday = collect($commitments->items)->filter(fn ($i) => $i['start_late'] || ($i['latest_start'] && $i['latest_start']->lessThanOrEqualTo(today())))->count();
@endphp
<x-filament::section heading="Engagements" description="Dates promises aux clients et charge face à la capacité" icon="heroicon-o-flag">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $commitmentsUrl }}">Tous les engagements →</a></x-slot>

    @if ($impossible || $overdue)
        <div class="gt-commit-banner gt-commit-banner-danger" role="alert" style="margin: 0 0 1rem">
            @if ($impossible)<span><strong>{{ $impossible }} intenable(s)</strong> : {{ Duration::format($commitments->overloadMinutes) }} de trop d'ici leurs dates, à renégocier.</span>@endif
            @if ($overdue)<span><strong>{{ $overdue }} dépassé(s)</strong>.</span>@endif
        </div>
    @endif

    <div class="gd-figures" style="grid-template-columns: repeat(4, 1fr); margin-bottom: 1rem">
        <div><div class="gd-figure-value">{{ $commitments->count() }}</div><div class="gd-kpi-label">engagement(s)</div></div>
        <div><div class="gd-figure-value">{{ Duration::format($commitments->remainingTotal(), '0') }}</div><div class="gd-kpi-label">à faire</div></div>
        <div><div class="gd-figure-value" @if ($startToday) style="color: var(--danger-600)" @endif>{{ $startToday }}</div><div class="gd-kpi-label">à commencer aujourd'hui au plus tard</div></div>
        <div><div class="gd-figure-value">{{ Duration::format(\App\Services\Commitments\Capacity::dailyMinutes(), '0') }}</div><div class="gd-kpi-label">capacité par jour</div></div>
    </div>

    @if ($rows->isEmpty())
        <p class="gd-muted gd-empty">Aucun engagement en cours. Une tâche devient un engagement avec « Promis au client le » et son temps prévu.</p>
    @else
        <ul class="gd-list">
            @foreach ($rows as $item)
                <li class="gd-row">
                    <a href="{{ \App\Filament\Pages\Dashboard::taskUrl($item['task']) }}">
                        <span class="gd-name">{{ $item['task']->name }}</span>
                        <span class="gd-client">
                            {{ $item['task']->client?->name }}{{ $item['task']->client ? ' · ' : '' }}reste {{ Duration::format($item['remaining'], '0 min') }}
                            · {{ $item['start_late'] ? 'aurait déjà dû commencer' : 'à commencer le '.$item['latest_start']->format('d/m') }}
                        </span>
                    </a>
                    <span class="gd-due">
                        <span class="gt-card-promise gt-promise-{{ CommitmentPlanner::badge($item) }}">{{ CommitmentPlanner::countdown($item['days_left']) }}</span>
                        {{ $item['task']->promised_on->format('d/m') }}
                    </span>
                </li>
            @endforeach
        </ul>
        @if ($commitments->count() > $rows->count())
            <a class="gd-more" href="{{ $commitmentsUrl }}">Voir les {{ $commitments->count() }} engagements →</a>
        @endif
    @endif
    @if ($toQualify)
        <a class="gd-more" href="{{ $commitmentsUrl }}" style="display: block">{{ $toQualify }} tâche(s) à qualifier →</a>
    @endif
</x-filament::section>
