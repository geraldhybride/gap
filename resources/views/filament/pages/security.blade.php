<x-filament-panels::page>
    <style>
        .gs-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); }
        .gs-dl { display: grid; grid-template-columns: max-content 1fr; gap: .5rem 1rem; font-size: .9rem; margin: 0; }
        .gs-dl dt { color: var(--gray-500); }
        .gs-dl dd { margin: 0; font-weight: 500; }
        .gs-ok { color: var(--success-600); }
        .gs-bad { color: var(--danger-600); }
        .gs-link { display: block; padding: .75rem; border-radius: .5rem; background: var(--gray-100); font-family: ui-monospace, monospace; font-size: .8rem; word-break: break-all; user-select: all; }
        .dark .gs-link { background: var(--gray-800); }
        .gs-note { font-size: .8rem; color: var(--gray-500); margin: .75rem 0 0; }
        .gs-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .gs-table th { text-align: left; color: var(--gray-500); font-weight: 500; padding: .25rem 0; }
        .gs-table td { padding: .25rem 0; border-top: 1px solid var(--gray-200); }
        .dark .gs-table td { border-color: var(--gray-700); }
    </style>

    @if ($this->newLink)
        <x-filament::section heading="Nouveau lien de secours" icon="heroicon-o-key">
            <span class="gs-link">{{ $this->newLink }}</span>
            <p class="gs-note">Copiez-le maintenant : il ne sera plus affiché. Ouvert depuis l'étranger, il donne accès à GAP pendant {{ $minutes }} minutes à cette adresse ; la connexion Google reste obligatoire.</p>
        </x-filament::section>
    @endif

    <div class="gs-grid">
        <x-filament::section heading="Blocage hors France" icon="heroicon-o-globe-europe-africa">
            <dl class="gs-dl">
                <dt>État</dt>
                <dd class="{{ $enabled ? 'gs-ok' : 'gs-bad' }}">{{ $enabled ? 'En marche' : 'Coupé (php artisan gap:filtre on)' }}</dd>
                <dt>Pays acceptés</dt>
                <dd>{{ $countries }}</dd>
                <dt>Base des pays</dt>
                <dd class="{{ $baseDate ? '' : 'gs-bad' }}">{{ $baseDate ? 'du '.$baseDate : 'absente : rien n\'est bloqué (php artisan geoip:update)' }}</dd>
            </dl>
            <p class="gs-note">{{ $attribution }}</p>
        </x-filament::section>

        <x-filament::section heading="Cette connexion" icon="heroicon-o-signal">
            <dl class="gs-dl">
                <dt>Adresse</dt>
                <dd>{{ $ip }}</dd>
                <dt>Pays</dt>
                <dd>{{ $country }}</dd>
            </dl>
        </x-filament::section>

        <x-filament::section heading="Lien de secours" icon="heroicon-o-key">
            <dl class="gs-dl">
                <dt>Lien actuel</dt>
                <dd>{{ $linkCreated ? 'créé le '.$linkCreated : 'aucun' }}</dd>
            </dl>
            <p class="gs-note">À créer avant un déplacement à l'étranger ou l'usage d'un VPN. En SSH : php artisan gap:filtre lien.</p>
        </x-filament::section>

        <x-filament::section heading="Sauvegarde de la base" icon="heroicon-o-circle-stack">
            <dl class="gs-dl">
                <dt>Dernière</dt>
                <dd class="{{ $backup['ok'] ? 'gs-ok' : 'gs-bad' }}">{{ $backup['label'] }}</dd>
            </dl>
            <p class="gs-note">Chaque nuit à 3 h 20, gardée {{ config('gap.backup.days') }} jours sur le serveur, hors du web. À la main : php artisan sauvegarde:base.</p>
        </x-filament::section>
    </div>

    <x-filament::section heading="Activité des 7 derniers jours" icon="heroicon-o-finger-print">
        <x-slot name="afterHeader">
            <x-filament::link :href="$historyUrl" icon="heroicon-m-arrow-right" icon-position="after">Historique complet</x-filament::link>
        </x-slot>
        <dl class="gs-dl" style="margin-bottom: 1rem">
            <dt>Connexions</dt><dd>{{ $summary['logins'] }}</dd>
            <dt>Connexions refusées</dt><dd class="{{ $summary['refused'] ? 'gs-bad' : '' }}">{{ $summary['refused'] }}</dd>
            <dt>Tentatives hors de France</dt><dd>{{ $summary['abroadHits'] }} ({{ $summary['abroad'] }} adresse{{ $summary['abroad'] > 1 ? 's' : '' }}, toutes bloquées)</dd>
            <dt>Lien de secours utilisé</dt><dd>{{ $summary['bypass'] }} fois</dd>
        </dl>
        @if ($recent->isNotEmpty())
            <table class="gs-table">
                <thead><tr><th>Date</th><th>Événement</th><th>Adresse</th><th>Pays</th></tr></thead>
                <tbody>
                    @foreach ($recent as $event)
                        <tr>
                            <td>{{ $event->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                            <td>{{ $event->typeLabel() }}@if ($event->type === 'country_refused' && $event->hits > 1) ({{ $event->hits }} tentatives)@endif</td>
                            <td>{{ $event->ip }}</td>
                            <td>{{ \App\Filament\Resources\AccessEvents\AccessEventResource::countryLabel($event->country) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    @if ($uses)
        <x-filament::section heading="Dernières utilisations du lien de secours">
            <table class="gs-table">
                <thead><tr><th>Date</th><th>Adresse</th><th>Pays</th></tr></thead>
                <tbody>
                    @foreach ($uses as $use)
                        <tr><td>{{ $use['at'] }}</td><td>{{ $use['ip'] }}</td><td>{{ $use['country'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
