<x-filament::section heading="Agents" icon="heroicon-o-cpu-chip">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $reportsUrl }}">Comptes rendus →</a></x-slot>
    @if ($nextAgent)
        <p class="gd-muted" style="margin: 0 0 .5rem">Prochain lancement : <strong>{{ $nextAgent->name }}</strong>, {{ $nextAgent->next_run_at->timezone(config('app.timezone'))->translatedFormat('D j/m à H:i') }}</p>
    @endif
    @if ($reports->isEmpty())
        <p class="gd-muted gd-empty">Aucun compte rendu reçu. <a class="gd-more" style="margin: 0" href="{{ $agentsUrl }}">Registre des agents →</a></p>
    @else
        @if ($unread)<p style="margin: 0 0 .5rem; font-size: .9rem"><span class="gd-unread">{{ $unread }}</span> compte{{ $unread > 1 ? 's' : '' }} rendu{{ $unread > 1 ? 's' : '' }} non lu{{ $unread > 1 ? 's' : '' }}</p>@endif
        <ul class="gd-list">
            @foreach ($reports as $report)
                <li class="gd-row">
                    <span><span @class(['gd-name', 'gd-unread' => ! $report->read_at])>{{ $report->title }}</span><span class="gd-client">{{ $report->agent }}</span></span>
                    <span class="gd-due">{{ $report->created_at?->format('d/m H:i') }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
