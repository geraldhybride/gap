{{-- Carte « Notes favorites » (0.10.6) : notes mises en favori, de la plus récemment ajoutée à la plus ancienne ; un clic ouvre la page de la note. --}}
<x-filament::section heading="Notes favorites" icon="heroicon-o-star">
    <x-slot name="afterHeader"><a class="gd-kpi-label" href="{{ $favoriteNotesUrl }}">Favoris →</a></x-slot>
    @if ($favoriteNotes->isEmpty())
        <p class="gd-muted gd-empty">Aucune note en favori. Dans la rubrique Notes, l'étoile d'une note la met ici.</p>
    @else
        <ul class="gd-list">
            @foreach ($favoriteNotes as $note)
                <li class="gd-row">
                    <a href="{{ \App\Filament\Resources\ClientNotes\ClientNoteResource::getUrl('edit', ['record' => $note]) }}">
                        <span class="gd-name">{{ $note->title }}</span>
                        <span class="gd-client">{{ $note->client?->name }}</span>
                    </a>
                    <span class="gd-due">{{ $note->occurred_on?->format('d/m/Y') }}</span>
                </li>
            @endforeach
        </ul>
        @if ($favoriteNotesCount > $favoriteNotes->count())
            <a class="gd-more" href="{{ $favoriteNotesUrl }}">Voir les {{ $favoriteNotesCount }} notes favorites →</a>
        @endif
    @endif
</x-filament::section>
