<x-filament-panels::page>
    <style>
        .gs-dl { display: grid; grid-template-columns: max-content 1fr; gap: .5rem 1rem; font-size: .9rem; margin: 0; }
        .gs-dl dt { color: var(--gray-500); }
        .gs-dl dd { margin: 0; font-weight: 500; }
        .gs-ok { color: var(--success-600); }
        .gs-bad { color: var(--danger-600); }
        .gs-note { font-size: .8rem; color: var(--gray-500); margin: .75rem 0 0; }
    </style>

    <x-filament::section heading="Hybride Manager" description="Liste des clients, en lecture seule, relue chaque nuit à 3 h 40." icon="heroicon-o-building-office-2">
        <dl class="gs-dl">
            <dt>Adresse</dt><dd>{{ $url }}</dd>
            <dt>Clé de l'API</dt><dd class="{{ $configured ? 'gs-ok' : 'gs-bad' }}">{{ $configured ? 'enregistrée (chiffrée)' : 'absente' }}</dd>
            <dt>Dernière lecture</dt>
            <dd class="{{ $last && ! $last['ok'] ? 'gs-bad' : '' }}">{{ $last ? $last['when'].' : '.$last['message'] : 'jamais' }}</dd>
            <dt>Clients de HM</dt><dd>{{ $count }} ({{ $linked }} reliés à un client de GAP)</dd>
        </dl>
        <p class="gs-note">GAP n'écrit jamais dans Hybride Manager.</p>
    </x-filament::section>

    <x-filament::section heading="Google Agenda" description="Agenda principal du compte, en lecture et en écriture (créneaux des tâches)." icon="heroicon-o-calendar-days">
        <dl class="gs-dl">
            <dt>État</dt>
            <dd class="{{ $calendar['connected'] ? 'gs-ok' : 'gs-bad' }}">{{ $calendar['connected'] ? 'connecté'.($calendar['account'] ? ' ('.$calendar['account']['email'].')' : '') : 'non connecté' }}</dd>
            @if ($calendar['connected'])
                <dt>Dernière lecture</dt>
                <dd class="{{ $calendar['last'] && ! $calendar['last']['ok'] ? 'gs-bad' : '' }}">{{ $calendar['last'] ? $calendar['last']['when'].' : '.$calendar['last']['message'] : 'jamais' }}</dd>
                <dt>Notifications de Google</dt>
                <dd class="{{ $calendar['channel'] ? '' : 'gs-bad' }}">{{ $calendar['channel'] ? 'actives jusqu\'au '.$calendar['channel'].' (renouvelées seules)' : 'inactives : relecture toutes les 15 minutes' }}</dd>
                <dt>Rendez-vous gardés</dt><dd>{{ $calendar['events'] }} ({{ $calendar['window'] }})</dd>
                <dt>Créneaux de tâches</dt><dd>{{ $calendar['slots'] }}</dd>
            @endif
        </dl>
        <p class="gs-note">Un créneau déplacé dans Google déplace la tâche dans GAP, et inversement. Supprimé dans Google, la tâche garde sa date mais perd son créneau.</p>
    </x-filament::section>

    <x-filament::section heading="Connecteur Claude" description="Serveur MCP de GAP, en lecture et en écriture, pour claude.ai et les agents." icon="heroicon-o-sparkles">
        <dl class="gs-dl">
            <dt>Adresse à donner à Claude</dt><dd><code>{{ $claude['url'] }}</code></dd>
            <dt>Connexions actives</dt>
            <dd class="{{ $claude['connections'] ? 'gs-ok' : '' }}">
                @forelse ($claude['connections'] as $c)
                    <div>{{ $c['name'] }} ({{ $c['account'] }}) : autorisé le {{ $c['since'] }}, dernier jeton le {{ $c['last'] }}</div>
                @empty
                    aucune
                @endforelse
            </dd>
            <dt>Dernier appel</dt><dd>{{ $claude['last'] ? $claude['last']['when'].' : outil « '.$claude['last']['tool'].' »' : 'jamais' }}</dd>
        </dl>
        <p class="gs-note">Sur claude.ai : Paramètres › Connecteurs › Ajouter un connecteur personnalisé, avec cette adresse. Claude ouvre alors la connexion Google de GAP, puis demande l'autorisation. Chaque écriture de Claude est notée dans Agents › Journal.</p>
    </x-filament::section>

    <x-filament::section heading="Extension Chrome" description="Chronos de GAP depuis Chrome : démarrer, mettre en pause, reprendre, arrêter." icon="heroicon-o-play-pause">
        <dl class="gs-dl">
            <dt>Connexion</dt>
            <dd class="{{ $extension['connections'] ? 'gs-ok' : '' }}">
                @forelse ($extension['connections'] as $c)
                    <div>{{ $c['account'] }} : autorisée le {{ $c['since'] }}, dernier jeton le {{ $c['last'] }}</div>
                @empty
                    aucune
                @endforelse
            </dd>
            <dt>Dernier appel</dt><dd>{{ $extension['last'] ?? 'jamais' }}</dd>
            <dt>Identifiant de l'extension</dt><dd><code>{{ $extension['id'] }}</code></dd>
        </dl>
        <p class="gs-note">Installation : bouton « Télécharger l'extension » en haut de la page, puis extraire le fichier .zip dans un dossier qui restera en place (Chrome lit l'extension à cet endroit). Dans Chrome : chrome://extensions › Mode développeur › « Charger l'extension non empaquetée », choisir le dossier <code>gap-chronos</code>. Épingler l'icône de GAP, cliquer dessus, puis « Se connecter à GAP ». Nouvelle version : remplacer le dossier, puis « Actualiser » l'extension dans chrome://extensions.</p>
    </x-filament::section>

    <x-filament::section heading="À venir" icon="heroicon-o-clock">
        <p class="gs-note" style="margin: 0">WhatsApp (mis de côté).</p>
    </x-filament::section>
</x-filament-panels::page>
