{{-- Une rubrique de la barre : à venir (grisée), lien direct (un écran), ou menu de plusieurs écrans. --}}
@php($key = $section['key'])

@if ($section['soon'] ?? false)
    <span class="lb-rail-btn lb-rail-soon" role="link" aria-disabled="true" tabindex="0"
          data-tip="{{ $section['label'] }} · bientôt disponible" aria-label="{{ $section['label'] }} (bientôt disponible)">
        <x-filament::icon :icon="$section['icon']" />
        <span class="lb-rail-label" aria-hidden="true">{{ $section['label'] }}</span>
    </span>
@elseif (isset($section['url']))
    {{-- Rubrique à page d'entrée (Tâches : dernière vue choisie) ; les onglets mènent aux autres écrans. --}}
    <a href="{{ $section['url'] }}" @class(['lb-rail-btn', 'lb-rail-on' => $section['active']])
       data-tip="{{ $section['label'] }}" aria-label="{{ $section['label'] }}" @if ($section['active']) aria-current="page" @endif>
        <x-filament::icon :icon="$section['icon']" />
        <span class="lb-rail-label" aria-hidden="true">{{ $section['label'] }}</span>
    </a>
@elseif (count($section['items']) === 1)
    @php($item = $section['items'][0])
    <a href="{{ $item['url'] }}" @class(['lb-rail-btn', 'lb-rail-on' => $item['active']])
       data-tip="{{ $section['label'] }}" aria-label="{{ $section['label'] }}" @if ($item['active']) aria-current="page" @endif>
        <x-filament::icon :icon="$section['icon']" />
        <span class="lb-rail-label" aria-hidden="true">{{ $section['label'] }}</span>
    </a>
@else
    <div class="lb-rail-entry" x-on:mouseenter="show('{{ $key }}')" x-on:mouseleave="hide()">
        <button type="button" @class(['lb-rail-btn', 'lb-rail-on' => $section['active']])
                aria-label="{{ $section['label'] }}" aria-haspopup="menu"
                x-bind:aria-expanded="open === '{{ $key }}'"
                x-bind:class="{ 'lb-rail-open': open === '{{ $key }}' }"
                x-on:click="show('{{ $key }}')">
            <x-filament::icon :icon="$section['icon']" />
            <span class="lb-rail-label" aria-hidden="true">{{ $section['label'] }}</span>
        </button>

        <div @class(['lb-rail-pop', 'lb-rail-pop-up' => $up]) x-show="open === '{{ $key }}'" x-cloak
             x-transition.opacity.duration.120ms role="menu" aria-label="{{ $section['label'] }}">
            <div class="lb-rail-menu">
                <p class="lb-rail-menu-title">{{ $section['label'] }}</p>
                @foreach ($section['items'] as $item)
                    <a href="{{ $item['url'] }}" role="menuitem" @class(['lb-rail-link', 'lb-rail-link-on' => $item['active']])
                       @if ($item['active']) aria-current="page" @endif>
                        @if ($item['icon'])
                            <x-filament::icon :icon="$item['icon']" />
                        @endif
                        <span class="lb-grow">{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif
