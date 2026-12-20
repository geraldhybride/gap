{{-- Carte « Idées à trier » (0.8.12) : demandes de fonctionnalités au statut Demande, les plus récentes d'abord. --}}
<x-filament::section heading="Idées à trier" icon="heroicon-o-light-bulb">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $ideasActiveUrl }}">Demandes →</a></x-slot>
    @if ($ideas->isEmpty())
        <p class="gd-muted gd-empty">Aucune idée à trier.@if ($ideasActive) {{ $ideasActive }} acceptée{{ $ideasActive > 1 ? 's' : '' }} ou en cours.@endif</p>
    @else
        <p style="margin: 0 0 .5rem; font-size: .9rem">
            <span class="gd-unread">{{ $ideasCount }}</span> idée{{ $ideasCount > 1 ? 's' : '' }} à trier@if ($ideasActive), {{ $ideasActive }} acceptée{{ $ideasActive > 1 ? 's' : '' }} ou en cours@endif
        </p>
        <ul class="gd-list">
            @foreach ($ideas as $idea)
                <li class="gd-row">
                    <a href="{{ $idea->url() }}">
                        <span class="gd-name">{{ $idea->title }}</span>
                        <span class="gd-client">{{ $idea->sectionLabel() }}@if ($idea->source === 'claude') · {{ $idea->author ?: 'Claude' }}@endif</span>
                    </a>
                    <span class="gd-due">{{ $idea->created_at?->format('d/m') }}</span>
                </li>
            @endforeach
        </ul>
        @if ($ideasCount > $ideas->count())
            <a class="gd-more" href="{{ $ideasUrl }}">Voir les {{ $ideasCount }} idées à trier →</a>
        @endif
    @endif
</x-filament::section>
