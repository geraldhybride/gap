{{-- Fiche d'une demande (App\Filament\Resources\FeatureRequests\FeatureRequestResource, action « Lire »). Variable : $request. --}}
@php
    use App\Models\FeatureRequest;
@endphp
<div class="gr-read">
    <div class="gr-meta">
        <x-filament::badge :color="$request->status->getColor()" :icon="$request->status->getIcon()">{{ $request->status->getLabel() }}</x-filament::badge>
        <span>{{ $request->sectionLabel() }}</span>
        @if ($request->priorityLabel())
            <span>Priorité {{ mb_strtolower($request->priorityLabel()) }}</span>
        @endif
        @if ($request->target_version && $request->status->isOpen())
            <span>Prévue en {{ $request->target_version }}</span>
        @endif
        @if ($request->delivered_version)
            <a href="{{ \App\Filament\Pages\Changelog::getUrl() }}#{{ FeatureRequest::versionAnchor($request->delivered_version) }}">Voir la version {{ $request->delivered_version }}</a>
        @endif
    </div>

    @if (filled($request->description))
        <div class="gr-text">{!! nl2br(e($request->description)) !!}</div>
    @else
        <p class="gr-empty">Pas de détails.</p>
    @endif

    @if ($request->rejection_reason)
        <div class="gr-reason"><strong>Motif du refus :</strong> {!! nl2br(e($request->rejection_reason)) !!}</div>
    @endif

    <ol class="gr-steps">
        @foreach ($request->timeline() as $step)
            <li><span>{{ $step['label'] }}</span><time>{{ $step['at']->setTimezone(config('app.timezone'))->format('d/m/Y à H:i') }}</time></li>
        @endforeach
    </ol>
    <p class="gr-author">Demande n° {{ $request->id }}, déposée par {{ $request->author ?: 'Gérald' }}{{ $request->source === 'claude' ? ' (connecteur Claude)' : '' }}.</p>
</div>
