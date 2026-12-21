{{-- Tâches › Engagements (0.12.0, App\Filament\Pages\TaskCommitments). Styles .gc-* de public/css/gap/theme.css. --}}
@php
    use App\Enums\CommitmentLevel;
    use App\Services\Commitments\CommitmentPlanner;
    use App\Support\Duration;

    $impossible = $plan->count(CommitmentLevel::Impossible);
    $overdue = $plan->count(CommitmentLevel::Overdue);
    $max = max(1, collect($weeks)->max(fn ($w) => max($w['due_total'], $w['capacity_total'])));
@endphp
<x-filament-panels::page>
    <div class="gc-figures">
        <div @class(['gc-figure', 'gc-figure-danger' => $plan->overloadMinutes > 0])>
            <div class="gc-figure-value">{{ $plan->overloadMinutes > 0 ? Duration::format($plan->overloadMinutes).' de trop' : ($plan->count() ? 'Tenable' : '—') }}</div>
            <div class="gc-figure-label">
                @if ($plan->overloadMinutes > 0)
                    {{ $impossible }} engagement(s) intenable(s) : à renégocier
                @elseif ($plan->count())
                    Tous les engagements tiennent dans la capacité
                @else
                    Aucun engagement en cours
                @endif
            </div>
        </div>
        <div @class(['gc-figure', 'gc-figure-danger' => $overdue > 0])>
            <div class="gc-figure-value">{{ $overdue }}</div>
            <div class="gc-figure-label">Dépassé(s)</div>
        </div>
        <div class="gc-figure">
            <div class="gc-figure-value">{{ $plan->count() }}</div>
            <div class="gc-figure-label">Engagement(s), {{ Duration::format($plan->remainingTotal(), '0 min') }} à faire</div>
        </div>
        <a class="gc-figure" href="{{ $settingsUrl }}" style="color: inherit; text-decoration: none">
            <div class="gc-figure-value">{{ Duration::format($daily, '0 min') }}</div>
            <div class="gc-figure-label">Capacité par jour ouvré (Réglages →)</div>
        </a>
    </div>

    <x-filament::section heading="Charge des 6 semaines à venir" description="Reste à faire des engagements dus, cumulé, face à la capacité cumulée" icon="heroicon-o-chart-bar">
        <div class="gc-legend"><span><i style="background: var(--primary-600)"></i>Dû (cumul)</span><span><i style="background: var(--gray-400)"></i>Capacité (cumul)</span></div>
        <div class="gc-weeks">
            @foreach ($weeks as $week)
                @php
                    $over = $week['due_total'] > $week['capacity_total'];
                @endphp
                <div class="gc-week">
                    <span>Sem. {{ $week['monday']->isoWeek() }} <span class="gc-sub">{{ $week['monday']->format('d/m') }}</span></span>
                    <div class="gc-week-bars">
                        <div @class(['gc-bar gc-bar-due', 'is-over' => $over])><span style="width: {{ round($week['due_total'] / $max * 100, 1) }}%"></span></div>
                        <div class="gc-bar gc-bar-cap"><span style="width: {{ round($week['capacity_total'] / $max * 100, 1) }}%"></span></div>
                    </div>
                    <span @class(['gc-week-figures', 'is-over' => $over])>{{ Duration::format($week['due_total'], '0') }} / {{ Duration::format($week['capacity_total'], '0') }}</span>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Engagements" description="Du plus grave au moins grave" icon="heroicon-o-flag">
        @if ($items->isEmpty())
            <p class="gc-sub">Aucun engagement. Pour en prendre un, ouvrez une tâche et remplissez « Promis au client le » (avec son temps prévu).</p>
        @else
            <div class="gc-scroll">
                <table class="gc-table">
                    <thead>
                        <tr><th>Tâche</th><th>Promis le</th><th>Reste à faire</th><th>À commencer au plus tard</th><th>Marge</th><th>Niveau</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            <tr wire:key="commit-{{ $item['task']->id }}">
                                <td>
                                    <button type="button" class="gc-task" wire:click="mountAction('editTask', { task: {{ $item['task']->id }} })">{{ $item['task']->name }}</button>
                                    @if ($item['task']->client)<span class="gc-sub">{{ $item['task']->client->name }}</span>@endif
                                </td>
                                <td class="num">{{ $item['task']->promised_on->format('d/m/Y') }}<span @class(['gc-sub', 'gc-late' => $item['days_left'] < 0])>{{ CommitmentPlanner::countdown($item['days_left']) }}</span></td>
                                <td class="num">{{ Duration::format($item['remaining'], '0 min') }}</td>
                                <td class="num">
                                    @if ($item['start_late'])
                                        <span class="gc-late">Aurait déjà dû commencer</span>
                                    @else
                                        {{ $item['latest_start']->isToday() ? 'Aujourd\'hui' : $item['latest_start']->translatedFormat('D d/m') }}
                                    @endif
                                </td>
                                <td @class(['num', 'gc-late' => $item['slack'] < 0 && $item['level'] !== CommitmentLevel::Overdue])>{{ $item['level'] === CommitmentLevel::Overdue ? '—' : ($item['slack'] < 0 ? '− '.Duration::format(-$item['slack']) : Duration::format($item['slack'], '0 min')) }}</td>
                                <td><x-filament::badge :color="$item['level']->getColor()">{{ $item['level']->getLabel() }}</x-filament::badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @if ($toQualify->isNotEmpty())
        <x-filament::section heading="À qualifier ({{ $toQualify->count() }})" description="Tâches qui avaient une échéance avant la 0.12.0 : engagement envers le client, ou simple jour prévu ?" icon="heroicon-o-question-mark-circle">
            <div class="gc-scroll">
                <table class="gc-table">
                    <thead><tr><th>Tâche</th><th>Échéance (jour prévu)</th><th>Temps prévu</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($toQualify as $task)
                            <tr wire:key="qualify-{{ $task->id }}">
                                <td>{{ $task->name }}@if ($task->client)<span class="gc-sub">{{ $task->client->name }}</span>@endif</td>
                                <td class="num">{{ $task->due_on?->format('d/m/Y') }}</td>
                                <td class="num">{{ $task->planned_minutes ? Duration::format($task->planned_minutes) : '—' }}</td>
                                <td>
                                    <div class="gc-actions">
                                        <x-filament::button size="sm" icon="heroicon-m-flag" wire:click="mountAction('editTask', { task: {{ $task->id }} })">Prendre l'engagement</x-filament::button>
                                        <x-filament::button size="sm" color="gray" wire:click="notCommitment({{ $task->id }})">Pas un engagement</x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
