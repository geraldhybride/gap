{{-- Une note d'intervention sur la fiche client (0.7.8) ou la page d'un projet (0.13.0 : $detachable = bouton « Retirer
     du projet »). Variable : $note (App\Models\ClientNote). --}}
@php use Filament\Support\Icons\Heroicon; @endphp
<article class="gn-note" wire:key="note-{{ $note->id }}">
    <div class="gn-date">{{ $note->occurred_on->format('d/m/Y') }}</div>
    <div>
        <header class="gn-head">
            <h3 class="gn-title"><a href="{{ \App\Filament\Resources\ClientNotes\ClientNoteResource::getUrl('edit', ['record' => $note]) }}">{{ $note->title }}</a></h3>
            @if ($note->tasks->isNotEmpty())
                <span class="gn-task">· {{ $note->tasks->count() > 1 ? 'tâches' : 'tâche' }} {{ $note->tasks->map(fn ($t) => '« '.$t->name.' »')->join(', ') }}</span>
            @endif
            <span class="gn-tools">
                <a href="{{ \App\Filament\Resources\ClientNotes\ClientNoteResource::getUrl('edit', ['record' => $note]) }}" title="Ouvrir la note">
                    <x-filament::icon :icon="Heroicon::OutlinedPencil" />
                </a>
                @if ($detachable ?? false)
                    <button type="button" title="Retirer du projet" aria-label="Retirer « {{ $note->title }} » du projet" wire:click="detachNote({{ $note->id }})">
                        <x-filament::icon :icon="Heroicon::OutlinedLinkSlash" />
                    </button>
                @endif
                <button type="button" title="Supprimer" wire:click="mountAction('deleteNote', { note: {{ $note->id }} })">
                    <x-filament::icon :icon="Heroicon::OutlinedTrash" />
                </button>
            </span>
        </header>

        @if (filled($note->body))
            <div class="gn-body">{!! $note->bodyHtml() !!}</div>
        @endif

        @if ($files = $note->files())
            <div class="gn-files">
                @foreach ($files as $file)
                    <a class="gn-file" href="{{ $file['url'] }}" target="_blank" rel="noopener" title="{{ $file['name'] }}">
                        <x-filament::icon :icon="Heroicon::OutlinedPaperClip" />
                        <span class="gn-file-name">{{ $file['name'] }}</span>
                        <span class="gn-file-size">{{ $file['size'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</article>
