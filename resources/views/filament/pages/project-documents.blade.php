{{-- Liens et documents d'un projet (0.14.0). Variable : $documents. Styles .gn-doc* partagés avec les notes. --}}
@php use Filament\Support\Icons\Heroicon; @endphp
<ul class="gn-doclist" style="margin-bottom: 0;">
    @foreach ($documents as $document)
        <li class="gn-doc" wire:key="document-{{ $document->id }}">
            <a class="gn-doc-thumb" href="{{ $document->href() }}" target="_blank" rel="noopener noreferrer" title="Ouvrir {{ $document->name }}">
                @if ($document->isLink())
                    <x-filament::icon :icon="Heroicon::OutlinedLink" style="width: 1.4rem; height: 1.4rem;" />
                @elseif ($document->isImage())
                    <img src="{{ $document->href() }}" alt="" loading="lazy">
                @else
                    <span>{{ $document->extension() ?: 'FICHIER' }}</span>
                @endif
            </a>
            <div class="gn-doc-text">
                <a class="gn-doc-name" href="{{ $document->href() }}" target="_blank" rel="noopener noreferrer" title="{{ $document->url ?? $document->name }}">{{ $document->name }}</a>
                <span class="gn-doc-size">{{ $document->detail() }} · ajouté le {{ $document->created_at->format('d/m/Y') }}</span>
            </div>
            <div class="gn-doc-actions">
                <button type="button" class="gn-doc-btn" wire:click="mountAction('editDocument', { document: {{ $document->id }} })" aria-label="Modifier « {{ $document->name }} »">
                    <x-filament::icon :icon="Heroicon::OutlinedPencil" /> Modifier
                </button>
                <button type="button" class="gn-doc-btn is-danger" wire:click="mountAction('deleteDocument', { document: {{ $document->id }} })" aria-label="Supprimer « {{ $document->name }} »">
                    <x-filament::icon :icon="Heroicon::OutlinedTrash" /> Supprimer
                </button>
            </div>
        </li>
    @endforeach
</ul>
