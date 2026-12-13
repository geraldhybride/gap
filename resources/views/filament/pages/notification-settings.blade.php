<x-filament-panels::page>
    <style>
        .gn-dl { display: grid; grid-template-columns: max-content 1fr; gap: .5rem 1rem; font-size: .9rem; margin: 0; }
        .gn-dl dt { color: var(--gray-500); }
        .gn-dl dd { margin: 0; font-weight: 500; }
        .gn-ok { color: var(--success-600); }
        .gn-bad { color: var(--danger-600); }
        .gn-note { font-size: .8rem; color: var(--gray-500); margin: .75rem 0 0; }
        .gn-steps { margin: 0; padding-left: 1.2rem; font-size: .9rem; display: grid; gap: .35rem; }
        .gn-cols { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); }
        .gn-cols h4 { margin: 0 0 .4rem; font-weight: 600; font-size: .9rem; }
        .gn-list { list-style: none; margin: 0; padding: 0; display: grid; gap: .5rem; font-size: .9rem; }
        .gn-list li { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .gn-small { font-size: .8rem; color: var(--gray-500); }
        .gn-link { font-size: .8rem; color: var(--danger-600); background: none; border: 0; cursor: pointer; padding: 0; }
        #gap-push-state { font-size: .9rem; margin: 0 0 .75rem; }
    </style>

    <x-filament::section heading="Installer GAP sur le téléphone" description="GAP s'ouvre alors comme une application, en plein écran, depuis son icône." icon="heroicon-o-device-phone-mobile">
        <div class="gn-cols">
            <div>
                <h4>iPhone (Safari)</h4>
                <ol class="gn-steps">
                    <li>Ouvrir <strong>{{ url('/') }}</strong> dans Safari et se connecter.</li>
                    <li>Bouton Partager, puis « Sur l'écran d'accueil ».</li>
                    <li>Ouvrir GAP depuis sa nouvelle icône, puis revenir sur cet écran pour activer les notifications (iOS 16.4 ou plus récent).</li>
                </ol>
            </div>
            <div>
                <h4>Android (Chrome)</h4>
                <ol class="gn-steps">
                    <li>Ouvrir <strong>{{ url('/') }}</strong> dans Chrome et se connecter.</li>
                    <li>Menu ⋮, puis « Installer l'application » (ou « Ajouter à l'écran d'accueil »).</li>
                    <li>Activer les notifications ci-dessous.</li>
                </ol>
            </div>
        </div>
        <p class="gn-note">Sur iPhone, les notifications ne sont possibles que dans GAP installé, pas dans un onglet de Safari.</p>
    </x-filament::section>

    <x-filament::section heading="Cet appareil" icon="heroicon-o-bell">
        @if (! $publicKey)
            <p class="gn-bad">Clés de notification impossibles à créer sur ce serveur (voir le journal) : les notifications sont indisponibles.</p>
        @else
        <div id="gap-push" data-key="{{ $publicKey }}" data-url="{{ route('push.subscribe') }}" wire:ignore>
            <p id="gap-push-state">Vérification…</p>
            <x-filament::button id="gap-push-on" icon="heroicon-o-bell-alert" style="display:none">Activer les notifications sur cet appareil</x-filament::button>
            <x-filament::button id="gap-push-off" color="gray" icon="heroicon-o-bell-slash" style="display:none">Couper sur cet appareil</x-filament::button>
        </div>
        <script src="{{ asset('js/gap/push.js') }}?v={{ @filemtime(public_path('js/gap/push.js')) }}" defer></script>
        @endif
    </x-filament::section>

    <x-filament::section heading="Appareils abonnés" icon="heroicon-o-device-tablet">
        @if ($devices)
            <ul class="gn-list">
                @foreach ($devices as $d)
                    <li>
                        <span><strong>{{ $d['device'] }}</strong> <span class="gn-small">depuis le {{ $d['since'] }}{{ $d['last'] ? ', dernière notification reçue le '.$d['last'] : '' }}</span>
                            @if ($d['failing'])<span class="gn-bad gn-small"> · dernier envoi en échec</span>@endif</span>
                        <button type="button" class="gn-link" wire:click="removeDevice({{ $d['id'] }})" wire:confirm="Retirer cet appareil ? Il ne recevra plus de notifications.">Retirer</button>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="gn-small">Aucun appareil : activez les notifications depuis GAP installé sur le téléphone.</p>
        @endif
    </x-filament::section>

    <x-filament::section heading="Notifications envoyées" icon="heroicon-o-adjustments-horizontal">
        <dl class="gn-dl">
            @foreach ($types as $t)
                <dt>{{ $t['label'] }}</dt><dd class="{{ $t['on'] ? 'gn-ok' : 'gn-bad' }}">{{ $t['on'] ? 'oui' : 'coupée' }}</dd>
            @endforeach
        </dl>
        @if ($recent)
            <h4 style="margin:1rem 0 .4rem; font-weight:600; font-size:.9rem;">Dernières notifications</h4>
            <ul class="gn-list">
                @foreach ($recent as $n)
                    <li><span><span class="gn-small">{{ $n['when'] }} · {{ $n['type'] }}</span> {{ $n['title'] }}</span>
                        <span class="gn-small {{ $n['delivered'] ? '' : 'gn-bad' }}">{{ $n['delivered'] }} appareil(s)</span></li>
                @endforeach
            </ul>
        @endif
        <p class="gn-note">Échéance proche : 30 minutes avant une tâche à heure fixe. Tâches en retard : chaque matin à 8 h. Chrono oublié : au-delà de 4 heures ou depuis la veille. Les rappels sont vérifiés toutes les 5 minutes.</p>
    </x-filament::section>
</x-filament-panels::page>
