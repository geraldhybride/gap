{{-- Bandeau des engagements (0.12.0), sous les onglets de chaque vue Tâches (inclus par filament.gap.section-tabs) :
     rouge si un engagement est intenable ou dépassé, orange s'il est serré, bleu s'il reste des tâches à qualifier.
     0.12.5 : « Voir les engagements » ouvre une fenêtre (même tableau que Tâches › Engagements) au lieu de quitter la page ;
     sur les pages avec EditsTasks (Kanban, Semaine, Terminées), le nom d'une tâche ouvre sa fiche. --}}
@php
    use App\Enums\CommitmentLevel;
    use App\Services\Commitments\CommitmentPlanner;
    use App\Support\Duration;

    $plan = CommitmentPlanner::current();
    $impossible = $plan->count(CommitmentLevel::Impossible);
    $overdue = $plan->count(CommitmentLevel::Overdue);
    $tight = $plan->count(CommitmentLevel::Tight);
    $toQualify = CommitmentPlanner::toQualify();
    $url = \App\Filament\Pages\TaskCommitments::getUrl();
    $current = \Livewire\Livewire::isLivewireRequest() ? \Livewire\Livewire::originalUrl() : url()->current();
    $path = strtok((string) $current, '?');
    $onPage = $path === $url;
    $editable = in_array($path, [\App\Filament\Pages\TaskBoard::getUrl(), \App\Filament\Pages\TaskWeek::getUrl(), \App\Filament\Pages\TasksDone::getUrl()], true);
    $see = '<button type="button" class="gt-commit-banner-link" x-on:click="$dispatch(\'open-modal\', { id: \'gap-commitments\' })">Voir les engagements</button>';
@endphp
@if ($impossible || $overdue)
    <div class="gt-commit-banner gt-commit-banner-danger" role="alert">
        <x-filament::icon icon="heroicon-m-exclamation-triangle" style="width: 1.2rem; height: 1.2rem" />
        @if ($impossible)<span><strong>{{ $impossible }} engagement(s) intenable(s)</strong> : {{ Duration::format($plan->overloadMinutes) }} de travail de trop d'ici leurs dates. À renégocier maintenant.</span>@endif
        @if ($overdue)<span><strong>{{ $overdue }} dépassé(s)</strong>.</span>@endif
        @unless ($onPage){!! $see !!}@endunless
    </div>
@elseif ($tight)
    <div class="gt-commit-banner gt-commit-banner-warning" role="status">
        <x-filament::icon icon="heroicon-m-flag" style="width: 1.1rem; height: 1.1rem" />
        <span><strong>{{ $tight }} engagement(s) serré(s)</strong> : peu de marge, à commencer sans attendre.</span>
        @unless ($onPage){!! $see !!}@endunless
    </div>
@elseif ($toQualify)
    <div class="gt-commit-banner gt-commit-banner-info" role="status">
        <span><strong>{{ $toQualify }} tâche(s) à qualifier</strong> : engagement envers le client, ou simple jour prévu ?</span>
        @unless ($onPage)<a href="{{ $url }}">Les revoir</a>@endunless
    </div>
@endif
@if (($impossible || $overdue || $tight) && ! $onPage)
    <x-filament::modal id="gap-commitments" width="6xl" heading="Engagements"
        :description="$plan->overloadMinutes > 0 ? Duration::format($plan->overloadMinutes).' de travail de trop d\'ici les dates promises' : 'Du plus grave au moins grave'">
        @include('filament.gap.tasks.commitments-table', ['items' => $plan->sorted(), 'editable' => $editable])
        <x-slot name="footer">
            <a href="{{ $url }}" class="gc-sub" style="text-decoration: underline">Ouvrir la page Engagements (charge des 6 semaines, bilan)</a>
        </x-slot>
    </x-filament::modal>
@endif
