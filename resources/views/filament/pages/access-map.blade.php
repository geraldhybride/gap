{{-- Carte du monde de l'historique des accès (0.18.0), au-dessus du tableau. Styles .lb-origins-* de public/css/gap/theme.css. --}}
@php
    use App\Support\WorldMap;

    $origins = $this->origins();
    $number = fn (int $value) => number_format($value, 0, ',', ' ');
@endphp

<div>
    @if ($origins['countries'] !== [])
        <section class="lb-card lb-origins" aria-labelledby="lb-origins-title" x-data="{ tip: null }">
            <div class="lb-origins-main">
                <h2 id="lb-origins-title" class="lb-origins-title">Origine des tentatives de connexion</h2>
                <p class="lb-muted">Plus la bulle est grande, plus il y a eu de tentatives. La carte suit l'onglet et les filtres du tableau.</p>
                <ul class="lb-origins-legend">
                    <li><i class="lb-origins-key"></i>Au moins un accès accepté</li>
                    <li><i class="lb-origins-key lb-origins-key-refused"></i>Toutes refusées</li>
                </ul>
                <div class="lb-origins-map">
                    <svg viewBox="0 0 {{ WorldMap::WIDTH }} {{ WorldMap::HEIGHT }}" role="group" aria-label="Carte du monde des tentatives de connexion">
                        <use href="{{ '/'.WorldMap::IMAGE }}#land" class="lb-origins-land" />
                        @foreach ($origins['countries'] as $country)
                            @if ($country['point'])
                                <g @class(['lb-origins-dot', 'lb-origins-refused' => $country['refused'] === $country['attempts']]) tabindex="0" role="img" wire:key="origin-{{ $country['code'] }}"
                                    aria-label="{{ $country['name'] }} : {{ $number($country['attempts']) }} {{ $country['attempts'] > 1 ? 'tentatives' : 'tentative' }}, dont refusées : {{ $number($country['refused']) }}"
                                    x-on:mouseenter="tip = $el.dataset" x-on:mouseleave="tip = null" x-on:focus="tip = $el.dataset" x-on:blur="tip = null"
                                    data-name="{{ $country['name'] }}" data-attempts="{{ $number($country['attempts']) }}" data-refused="{{ $number($country['refused']) }}" data-addresses="{{ $number($country['addresses']) }}"
                                    data-x="{{ $country['point'][0] / WorldMap::WIDTH * 100 }}" data-y="{{ $country['point'][1] / WorldMap::HEIGHT * 100 }}">
                                    <circle cx="{{ $country['point'][0] }}" cy="{{ $country['point'][1] }}" r="{{ max(14, $country['radius']) }}" class="lb-origins-hit" />
                                    <circle cx="{{ $country['point'][0] }}" cy="{{ $country['point'][1] }}" r="{{ $country['radius'] }}" class="lb-origins-bubble" />
                                </g>
                            @endif
                        @endforeach
                    </svg>
                    <div class="lb-origins-tip" x-show="tip" x-cloak aria-hidden="true"
                        x-bind:style="tip ? { left: Math.min(82, Math.max(18, tip.x)) + '%', top: tip.y + '%', transform: tip.y < 35 ? 'translate(-50%, 1.5rem)' : 'translate(-50%, calc(-100% - 1.5rem))' } : {}">
                        <strong x-text="tip?.name"></strong>
                        <span>Tentatives : <b x-text="tip?.attempts"></b></span>
                        <span>Dont refusées : <b x-text="tip?.refused"></b></span>
                        <span>Adresses IP : <b x-text="tip?.addresses"></b></span>
                    </div>
                </div>
            </div>
            <div class="lb-origins-side">
                <h3 class="lb-origins-subtitle">Principaux pays</h3>
                <ol class="lb-origins-list">
                    @foreach (array_slice($origins['countries'], 0, 8) as $country)
                        <li><span>{{ $country['name'] }}</span><strong>{{ $number($country['attempts']) }}</strong></li>
                    @endforeach
                </ol>
                <p class="lb-muted">{{ $number($origins['attempts']) }} {{ $origins['attempts'] > 1 ? 'tentatives' : 'tentative' }}, {{ count($origins['countries']) }} {{ count($origins['countries']) > 1 ? 'origines' : 'origine' }}.
                    Position au niveau du pays, pas de la ville. {{ \App\Services\Security\GeoIp::ATTRIBUTION }}.</p>
            </div>
        </section>
    @endif
</div>
