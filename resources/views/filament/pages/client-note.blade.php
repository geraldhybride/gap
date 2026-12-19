{{-- Une note d'intervention sur la fiche client (0.7.8). Variable : $note (App\Models\ClientNote). --}}
@php use Filament\Support\Icons\Heroicon; @endphp
<article class="gn-note" wire:key="note-{{ $note->id }}">
    <div class="gn-date">{{ $note->occurred_on->format('d/m/Y') }}</div>
    <div>
        <header class="gn-head">
            <h3 class="gn-title">{{ $note->title }}</h3>
            @if ($note->tasks->isNotEmpty())
                <span class="gn-task">· {{ $note->tasks->count() > 1 ? 'tâches' : 'tâche' }} {{ $note->tasks->map(fn ($t) => '« '.$t->name.' »')->join(', ') }}</span>
            @endif
            <span class="gn-tools">
                <button type="button" title="Modifier" wire:click="mountAction('editNote', { note: {{ $note->id }} })">
                    <x-filament::icon :icon="Heroicon::OutlinedPencil" />
                </button>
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
