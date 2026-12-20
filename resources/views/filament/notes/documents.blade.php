{{-- Documents d'une note, sur sa page (0.9.1) : liste avec aperçu des images, Ouvrir (nouvel onglet ; PDF et images
     s'affichent dans le navigateur) et Retirer (EditClientNote::removeDocument). Variable : $files (ClientNote::files()). --}}
@php use Filament\Support\Icons\Heroicon; @endphp
@if ($files)
    <ul class="gn-doclist">
        @foreach ($files as $file)
            <li class="gn-doc" wire:key="doc-{{ $file['index'] }}-{{ md5($file['name']) }}">
                <a class="gn-doc-thumb" href="{{ $file['url'] }}" target="_blank" rel="noopener" title="Ouvrir {{ $file['name'] }}">
                    @if (in_array($file['extension'], ['JPG', 'JPEG', 'PNG', 'WEBP', 'GIF'], true))
                        <img src="{{ $file['url'] }}" alt="" loading="lazy">
                    @else
                        <span>{{ $file['extension'] ?: 'FICHIER' }}</span>
                    @endif
                </a>
                <div class="gn-doc-text">
                    <a class="gn-doc-name" href="{{ $file['url'] }}" target="_blank" rel="noopener">{{ $file['name'] }}</a>
                    <span class="gn-doc-size">{{ $file['size'] }}</span>
                </div>
                <div class="gn-doc-actions">
                    <a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="gn-doc-btn">
                        <x-filament::icon :icon="Heroicon::OutlinedArrowTopRightOnSquare" /> Ouvrir
                    </a>
                    <button type="button" class="gn-doc-btn is-danger"
                        wire:click="removeDocument({{ $file['index'] }})"
                        wire:confirm="Retirer « {{ $file['name'] }} » de la note ? Le fichier sera effacé.">
                        <x-filament::icon :icon="Heroicon::OutlinedTrash" /> Retirer
                    </button>
                </div>
            </li>
        @endforeach
    </ul>
@endif
