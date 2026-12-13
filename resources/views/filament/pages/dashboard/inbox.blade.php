<x-filament::section heading="Inbox à trier" description="Dernières tâches arrivées, sans suivi décidé" icon="heroicon-o-inbox-arrow-down">
    @if ($inbox->isEmpty())
        <p class="gd-muted gd-empty">L'Inbox est vide.</p>
    @else
        @include('filament.pages.dashboard._tasks', ['rows' => $inbox, 'mode' => 'created'])
        <a class="gd-more" href="{{ $inboxUrl }}">Trier les {{ $inboxCount }} tâches de l'Inbox →</a>
    @endif
</x-filament::section>
