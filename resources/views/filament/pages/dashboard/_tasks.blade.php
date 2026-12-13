{{-- Lignes de tâches d'une carte : $rows, $mode « due » (échéance, en rouge si en retard) ou « created » (date d'arrivée). --}}
<ul class="gd-list">
    @foreach ($rows as $task)
        <li class="gd-row">
            <a href="{{ \App\Filament\Pages\Dashboard::taskUrl($task) }}"><span class="gd-name">{{ $task->name ?: '(sans titre)' }}</span>@if ($task->client)<span class="gd-client">{{ $task->client->name }}</span>@endif</a>
            @if (($mode ?? 'due') === 'created')
                <span class="gd-due">{{ $task->created_at?->format('d/m') }}</span>
            @else
                <span @class(['gd-due', 'gd-due-late' => $task->isLate()])>{{ $task->dueLabel() }}</span>
            @endif
        </li>
    @endforeach
</ul>
