{{--
    Barre de navigation de GAP (grand écran), reprise du Labo de Hybride Manager : un picto par rubrique, nom court
    dessous, rubriques à venir grisées, menu pour une rubrique de plusieurs écrans. Données : App\Filament\GapNavigation::rail().
    Sur mobile, le menu latéral de Filament reste (même classement). Styles .lb-rail-* dans public/css/gap/theme.css.
--}}
@php($nav = \App\Filament\GapNavigation::rail())

<nav class="lb-rail lb-rail-labels" aria-label="Navigation de GAP"
     x-data="{ open: null, timer: null,
               show(key) { clearTimeout(this.timer); this.open = key },
               hide() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = null, 180) } }"
     x-on:keydown.escape.window="open = null"
     x-on:click.outside="open = null">
    <ul class="lb-rail-list">
        @foreach ($nav['main'] as $section)
            <li>@include('filament.gap.partials.rail-entry', ['section' => $section, 'up' => false])</li>
        @endforeach
    </ul>

    <div class="lb-rail-bottom">
        <a href="{{ \App\Filament\Pages\Changelog::getUrl() }}" class="lb-rail-version" title="GAP · voir les nouveautés">
            v{{ \App\Support\AppVersion::number() }}
        </a>
        @if ($nav['admin'])
            @include('filament.gap.partials.rail-entry', ['section' => $nav['admin'], 'up' => true])
        @endif
    </div>
</nav>
