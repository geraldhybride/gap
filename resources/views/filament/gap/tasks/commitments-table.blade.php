{{-- Tableau des engagements, du plus grave au moins grave (0.12.0). Partagé par Tâches › Engagements et la fenêtre
     « Voir les engagements » du bandeau (0.12.5). $editable : le nom ouvre la fiche (pages avec EditsTasks). --}}
<div class="gc-scroll">
    <table class="gc-table">
        <thead>
            <tr><th>Tâche</th><th>Promis le</th><th>Reste à faire</th><th>À commencer au plus tard</th><th>Marge</th><th>Niveau</th></tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr wire:key="commit-{{ $item['task']->id }}">
                    <td>
                        @if ($editable)
                            <button type="button" class="gc-task" x-on:click="$dispatch('close-modal', { id: 'gap-commitments' })" wire:click="mountAction('editTask', { task: {{ $item['task']->id }} })">{{ $item['task']->name }}</button>
                        @else
                            <strong>{{ $item['task']->name }}</strong>
                        @endif
                        @if ($item['task']->client)<span class="gc-sub">{{ $item['task']->client->name }}</span>@endif
                    </td>
                    <td class="num">{{ $item['task']->promised_on->format('d/m/Y') }}<span @class(['gc-sub', 'gc-late' => $item['days_left'] < 0])>{{ \App\Services\Commitments\CommitmentPlanner::countdown($item['days_left']) }}</span></td>
                    <td class="num">{{ \App\Support\Duration::format($item['remaining'], '0 min') }}</td>
                    <td class="num">
                        @if ($item['start_late'])
                            <span class="gc-late">Aurait déjà dû commencer</span>
                        @else
                            {{ $item['latest_start']->isToday() ? 'Aujourd\'hui' : $item['latest_start']->translatedFormat('D d/m') }}
                        @endif
                    </td>
                    <td @class(['num', 'gc-late' => $item['slack'] < 0 && $item['level'] !== \App\Enums\CommitmentLevel::Overdue])>{{ $item['level'] === \App\Enums\CommitmentLevel::Overdue ? '—' : ($item['slack'] < 0 ? '− '.\App\Support\Duration::format(-$item['slack']) : \App\Support\Duration::format($item['slack'], '0 min')) }}</td>
                    <td><x-filament::badge :color="$item['level']->getColor()">{{ $item['level']->getLabel() }}</x-filament::badge></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
