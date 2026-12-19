{{-- Lecture d'une note dans la rubrique Notes (0.7.9). Variable : $note (App\Models\ClientNote). --}}
@php use Filament\Support\Icons\Heroicon; @endphp
<div class="gn-read">
    <p class="gn-read-meta">
        {{ $note->occurred_on->locale('fr')->translatedFormat('l j F Y') }} ·
        <a href="{{ \App\Filament\Resources\Clients\ClientResource::getUrl('view', ['record' => $note->client_id]) }}#notes">{{ $note->client->name }}</a>
        @if ($note->tasks->isNotEmpty()) · {{ $note->tasks->count() > 1 ? 'tâches' : 'tâche' }} {{ $note->tasks->map(fn ($t) => '« '.$t->name.' »')->join(', ') }}@endif
    </p>

    @if (\App\Models\ClientNote::hasText($note->body))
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
