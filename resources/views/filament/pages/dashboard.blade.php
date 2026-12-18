{{--
    Accueil de GAP (App\Filament\Pages\Dashboard). 0.7.6 : cartes au choix (App\Support\DashboardCards), une vue par
    carte dans filament/pages/dashboard/<clé>. Mode personnalisation repris de Hybride Manager : chaque carte du
    catalogue est rendue dans un emplacement .lb-dash-slot ; ordre et affichage tenus par Alpine (propriété CSS
    « order »), envoyés à saveLayout() à l'enregistrement. Styles .lb-dash-* dans public/css/gap/theme.css.
--}}
@php
    use App\Support\DashboardCards;
    use Filament\Support\Icons\Heroicon;
    use Illuminate\Support\Js;

    $widthLabel = fn (int $columns) => match ($columns) { 4 => 'Toute la ligne', 2 => '2 colonnes', default => '1 colonne' };
@endphp
<x-filament-panels::page>
    <style>
        .gd-kpis { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr)); }
        @media (max-width: 640px) { .gd-kpis { gap: .6rem; } .gd-kpi { padding: .8rem 1rem; } .gd-kpi-value { font-size: 1.35rem; } }
        .gd-kpi { display: block; background: var(--lb-card, #fff); border-radius: 1.25rem; box-shadow: var(--lb-shadow); padding: 1rem 1.25rem; color: inherit; text-decoration: none; }
        a.gd-kpi:hover { box-shadow: var(--lb-shadow), 0 0 0 2px var(--primary-200); }
        .gd-kpi-value { font-size: 1.6rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gd-kpi-label, .gd-muted { font-size: .8rem; color: var(--gray-500); }
        .gd-cards > div { display: flex; flex-direction: column; min-width: 0; }
        .gd-cards > div > .fi-section, .lb-dash-slot-body > .fi-section { flex: 1; }
        .gd-empty { margin: 0; }
        @media (max-width: 640px) { .gd-figures { grid-template-columns: 1fr 1fr; } }
        .gd-list { list-style: none; margin: 0; padding: 0; }
        .gd-row { display: flex; gap: .75rem; align-items: baseline; justify-content: space-between; padding: .5rem 0; border-top: 1px solid var(--gray-200); font-size: .9rem; }
        .gd-row:first-child { border-top: 0; padding-top: 0; }
        .dark .gd-row { border-color: var(--gray-700); }
        .gd-row a { color: inherit; text-decoration: none; min-width: 0; }
        .gd-row a:hover .gd-name { color: var(--primary-600); text-decoration: underline; }
        .dark .gd-row a:hover .gd-name { color: var(--primary-400); }
        .gd-name { font-weight: 500; }
        .gd-client { display: block; font-size: .78rem; color: var(--gray-500); }
        .gd-due { flex: none; font-size: .8rem; color: var(--gray-500); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .gd-due-late { color: var(--danger-600); font-weight: 600; }
        .gd-more { display: inline-block; margin-top: .75rem; font-size: .85rem; font-weight: 600; color: var(--primary-600); text-decoration: none; }
        .dark .gd-more { color: var(--primary-400); }
        .gd-more:hover { text-decoration: underline; }
        .gd-event { display: grid; grid-template-columns: 7.5rem 1fr; gap: .75rem; padding: .4rem 0; border-top: 1px solid var(--gray-200); font-size: .9rem; }
        .gd-event:first-child { border-top: 0; }
        .dark .gd-event { border-color: var(--gray-700); }
        .gd-event-time { font-weight: 600; color: var(--primary-700); font-variant-numeric: tabular-nums; }
        .dark .gd-event-time { color: var(--primary-300); }
        .gd-alert { border-radius: 1rem; padding: .85rem 1.1rem; background: var(--danger-50); color: var(--danger-700); font-size: .9rem; }
        .gd-bar-row { padding: .45rem 0; font-size: .9rem; }
        .gd-bar-head { display: flex; justify-content: space-between; gap: .75rem; }
        .gd-bar { position: relative; height: .45rem; margin-top: .3rem; border-radius: 999px; background: var(--gray-100); overflow: hidden; }
        .dark .gd-bar { background: var(--gray-800); }
        .gd-bar span { position: absolute; inset: 0 auto 0 0; border-radius: inherit; }
        .gd-bar .gd-bar-all { background: var(--primary-200); }
        .gd-bar .gd-bar-bill { background: var(--primary-600); }
        .dark .gd-bar .gd-bar-all { background: var(--primary-900); }
        .dark .gd-bar .gd-bar-bill { background: var(--primary-400); }
        .gd-figures { display: grid; grid-template-columns: repeat(3, 1fr); gap: .75rem; }
        .gd-figure-value { font-size: 1.25rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gd-unread { font-weight: 700; }
    </style>

    @foreach ($forgotten as $timer)
        <div class="gd-alert" role="alert">
            @if ($timer->isPaused())
                Chrono oublié ? En pause depuis le {{ $timer->paused_at->timezone(config('app.timezone'))->format('d/m à H:i') }} sur « {{ $timer->label() }} ». Arrêtez-le depuis la barre du haut.
            @else
                Chrono oublié ? Il tourne depuis le {{ $timer->started_at->timezone(config('app.timezone'))->format('d/m à H:i') }} sur « {{ $timer->label() }} ». Arrêtez-le depuis la barre du haut, en indiquant l'heure de fin.
            @endif
        </div>
    @endforeach

    @if ($editor)
        <div class="lb-dash-editor" wire:key="gd-dash-editor"
            x-data="{
                order: {{ Js::from($editor['order']) }},
                defaults: {{ Js::from($editor['default']) }},
                isDefault: {{ Js::from($editor['isDefault']) }},
                drag: null,
                over: null,
                saving: false,
                shown(k) { return this.order.includes(k) },
                pos(k) { return this.order.indexOf(k) },
                place(k, before) {
                    const list = this.order.filter((x) => x !== k)
                    const i = before ? list.indexOf(before) : -1
                    if (i < 0) { list.push(k) } else { list.splice(i, 0, k) }
                    this.order = list
                    this.drag = null
                    this.over = null
                    this.isDefault = false
                },
                shift(k, d) {
                    const i = this.order.indexOf(k)
                    const j = i + d
                    if (j < 0 || j >= this.order.length) return
                    const list = [...this.order]
                    list[i] = list[j]
                    list[j] = k
                    this.order = list
                    this.isDefault = false
                },
                hide(k) { this.order = this.order.filter((x) => x !== k); this.isDefault = false },
                reset() { this.order = [...this.defaults]; this.isDefault = true },
                save() { this.saving = true; $wire.saveLayout(this.order, this.isDefault).finally(() => { this.saving = false }) },
            }">
            <div class="lb-dash-editbar" role="region" aria-label="Mode personnalisation">
                <x-filament::icon :icon="Heroicon::OutlinedSquares2x2" class="lb-dash-editbar-icon" />
                <div class="lb-dash-editbar-text">
                    <strong>Mode personnalisation</strong>
                    <span>Glissez une carte pour la déplacer (ou ‹ ›), ✕ pour la masquer ; ajoutez-en depuis la réserve. Rien n'est gardé avant « Enregistrer ».</span>
                </div>
                <button type="button" class="lb-dash-editbar-btn" x-on:click="reset()">Disposition par défaut</button>
                <button type="button" class="lb-dash-editbar-btn" wire:click="stopEditing">Annuler</button>
                <button type="button" class="lb-dash-editbar-btn lb-dash-editbar-save" x-on:click="save()" x-bind:disabled="saving">Enregistrer</button>
            </div>

            <div class="lb-dash-edit">
                <div class="lb-grid lb-dash-edit-grid">
                    @foreach ($editor['cards'] as $key => $card)
                        <div class="lb-dash-slot {{ DashboardCards::spanClass($key) }}" wire:key="slot-{{ $key }}" draggable="true"
                            x-show="shown(@js($key))" x-bind:style="{ order: pos(@js($key)) }"
                            x-bind:class="{ 'is-over': over === @js($key) && drag && drag !== @js($key), 'is-dragging': drag === @js($key) }"
                            x-on:dragstart="drag = @js($key); $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', @js($key))"
                            x-on:dragend="drag = null; over = null"
                            x-on:dragover.prevent="if (drag) over = @js($key)"
                            x-on:drop.prevent="if (drag) place(drag, @js($key))">
                            <div class="lb-dash-slot-tools">
                                <x-filament::icon :icon="Heroicon::OutlinedArrowsPointingOut" class="lb-dash-slot-grip" />
                                <strong>{{ $card['label'] }}</strong>
                                <span class="lb-dash-slot-width">{{ $widthLabel($card['columns']) }}</span>
                                <button type="button" class="lb-dash-slot-btn" x-on:click="shift(@js($key), -1)" aria-label="Avancer « {{ $card['label'] }} »" title="Avancer">‹</button>
                                <button type="button" class="lb-dash-slot-btn" x-on:click="shift(@js($key), 1)" aria-label="Reculer « {{ $card['label'] }} »" title="Reculer">›</button>
                                <button type="button" class="lb-dash-slot-btn lb-dash-slot-hide" x-on:click="hide(@js($key))" aria-label="Masquer « {{ $card['label'] }} »" title="Masquer">✕</button>
                            </div>
                            <div class="lb-dash-slot-body" inert>
                                @include('filament.pages.dashboard.'.$key)
                            </div>
                        </div>
                    @endforeach
                    <div class="lb-dash-end lb-span-4" style="order: 9999"
                        x-bind:class="{ 'is-over': over === '__end' }"
                        x-on:dragover.prevent="if (drag) over = '__end'"
                        x-on:drop.prevent="if (drag) place(drag, null)">Déposez une carte ici pour l'ajouter à la fin</div>
                </div>

                <aside class="lb-dash-reserve" aria-label="Réserve de cartes">
                    <div>
                        <h2 class="lb-title">Réserve de cartes</h2>
                        <p class="lb-muted">Glissez une carte dans la grille, ou « + » pour l'ajouter à la fin.</p>
                    </div>
                    <div class="lb-dash-reserve-legend" aria-hidden="true">
                        <span><i class="is-on"></i>colonne occupée</span>
                        <span><i></i>libre</span>
                    </div>
                    @foreach ($editor['groups'] as $group)
                        @php
                            $keys = array_keys(array_filter($editor['cards'], fn (array $c) => $c['group'] === $group));
                        @endphp
                        <div class="lb-dash-reserve-group">
                            <h3>{{ $group }}</h3>
                            <p class="lb-muted" x-show="{{ Js::from($keys) }}.every((k) => shown(k))">Toutes affichées.</p>
                            @foreach ($keys as $key)
                                @php
                                    $card = $editor['cards'][$key];
                                @endphp
                                <div class="lb-dash-tile" wire:key="tile-{{ $key }}" draggable="true" x-show="! shown(@js($key))"
                                    x-on:dragstart="drag = @js($key); $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', @js($key))"
                                    x-on:dragend="drag = null; over = null">
                                    <div class="lb-dash-tile-text">
                                        <strong>{{ $card['label'] }}</strong>
                                        <span>{{ $card['description'] }}@if (! $card['available']) (Google Agenda à connecter)@endif</span>
                                        <span class="lb-dash-tile-width" role="img" aria-label="{{ $widthLabel($card['columns']) }}">
                                            @foreach ([1, 2, 3, 4] as $i)
                                                <i @class(['is-on' => $i <= $card['columns']])></i>
                                            @endforeach
                                            <small>{{ $widthLabel($card['columns']) }}</small>
                                        </span>
                                    </div>
                                    <button type="button" class="lb-dash-tile-add" x-on:click="place(@js($key), null)" aria-label="Ajouter « {{ $card['label'] }} »" title="Ajouter à la fin">+</button>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </aside>
            </div>
        </div>
    @else
        <div class="lb-grid gd-cards">
            @forelse ($cards as $key)
                <div class="{{ DashboardCards::spanClass($key) }}" wire:key="card-{{ $key }}">
                    @include('filament.pages.dashboard.'.$key)
                </div>
            @empty
                <section class="lb-card lb-span-4" style="text-align: center; padding: 2.5rem 1rem">
                    <h2 class="lb-title">Aucune carte affichée</h2>
                    <p class="lb-muted">Cliquez sur « Personnaliser » en haut de la page pour choisir les cartes de l'accueil.</p>
                </section>
            @endforelse
        </div>
    @endif
</x-filament-panels::page>
