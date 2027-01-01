# GAP (Gérald App)

Poste de pilotage personnel de Gérald pour son activité chez Hybride Conseil : tâches par client, temps passé
(lean : touch time, lead time), Google Agenda, agents Claude (tâches planifiées de claude.ai), WhatsApp.
Un seul utilisateur. Sur https://g.hybride.app. Version : voir `VERSION` ; historique dans `CHANGELOG.md`.
Cahier des charges du 10/12/2026 : https://claude.ai/artifact/CYqAAyzS8Kyfj6UGNFKjcS (8 étapes, versions 0.1.0 à 0.8.0,
chacune mise en ligne et validée par Gérald avant la suivante).

## Lien avec Hybride Manager (HM)

- GAP est une application À PART : dépôt, base et déploiement séparés. Ne jamais mélanger son code avec celui de HM
  (`E:\300 - Hybride Conseil\hybride.app\suivi-sites-1.0.0\suivi-sites`).
- GAP lit HM par une API en lecture (étape 2 : clients), n'y écrit jamais.
- Thème, barre de pictos, connexion Google, géolocalisation et lien de secours sont COPIÉS de HM, pas partagés : GAP
  les fait évoluer seul.

## Stack

- PHP 8.3, Laravel 13, Filament 4 (un seul panneau `app`, à la racine : `App\Providers\Filament\GapPanelProvider`),
  Socialite (Google), `maxmind-db/reader` (base des pays DB-IP Lite).
- Base MySQL (MariaDB 11.4) en production, SQLite en local et dans les tests. File d'attente `database`, traitée par
  le planificateur (`queue:work --stop-when-empty`). Pas de build front (ni Vite, ni npm).
- Thème : `public/css/gap/theme.css` (copie de `labo.css` de HM, classes `.fi-*` de Filament et `.lb-*` du Labo),
  chargé par la vue `filament.gap.theme`. Navigation : `App\Filament\GapNavigation` (rubriques ; `soon` = étape à
  venir, grisée), barre `filament.gap.rail`, menu latéral sur mobile. Un nouvel écran se range dans `sections()`.

## Socle (0.1.0)

- Connexion : Google uniquement (`App\Http\Controllers\Auth\GoogleController`, page `App\Filament\Pages\Auth\GoogleLogin`),
  réservée à `config('gap.allowed_email')` (`GAP_ALLOWED_EMAIL`), adresse vérifiée par Google. `User::canAccessPanel()`
  revérifie l'adresse. Pas de mot de passe. Adresses du connecteur seul (0.7.10) : voir « Connecteur Claude ». Identifiants OAuth : `GOOGLE_OAUTH_CLIENT_ID/SECRET`, retour
  `/auth/google/callback`.
- Blocage hors France : middleware GLOBAL `App\Http\Middleware\RestrictToFrance` (prepend dans `bootstrap/app.php` :
  Filament n'utilise pas le groupe « web »). Pays de `config('gap.country_filter.countries')` (FR) d'après
  `App\Services\Security\GeoIp` (`storage/app/geoip`, `geoip:update` le 5 du mois). Chemins ouverts :
  `RestrictToFrance::OPEN_PATHS` (up, acces-secours, webhooks, mcp et OAuth du futur connecteur Claude). Adresses
  privées : toujours ouvertes. Base absente : rien n'est bloqué (signalé à l'écran Sécurité). Secours SSH :
  `php artisan gap:filtre etat|on|off|lien`.
- Lien de secours : `App\Services\Security\TemporaryAccess` (empreinte du secret dans `app_settings`
  `security.bypass`, route `access.bypass` `/acces-secours/{jeton}`, 10 minutes pour l'adresse, utilisations notées).
- Historique des accès (0.10.0) : table `access_events`, modèle `App\Models\AccessEvent` (`TYPES`, `record()`, jamais
  bloquant ; `countryRefused()` regroupe les refus hors de France par adresse et par heure dans `hits`). Écrit par
  `GoogleController` (login, connector_login, login_refused), `RestrictToFrance` (country_refused),
  `TemporaryAccessController` (bypass_used), l'action de l'écran Sécurité (bypass_created) et l'écouteur `Logout`
  (`AppServiceProvider`). Écran `AccessEventResource` (Réglages › Historique des accès, `/historique-acces`), résumé
  `AccessEventResource::summary()` aussi sur l'écran Sécurité. Carte du monde (0.18.0) au-dessus du tableau :
  `ListAccessEvents::origins()` (types `AccessEvent::ATTEMPTS`, suit l'onglet et les filtres), vue
  `filament.pages.access-map`, fond `App\Support\WorldMap` (Natural Earth, hébergé ici ; copie de HM).
  Tableau par date ; groupement par pays en option (0.20.1), même ordre que la carte. Détail (0.19.0) : `AccessDetail`, UNE ligne par tentative
  (`capture()`, appelé par `AccessEvent` ; 12 mois, 500 par adresse et par jour ; jamais de cookie, de contenu de
  formulaire, de paramètre secret ni de jeton de secours), lu par `App\Services\Security\AccessHistory` (action
  « Détail » du tableau, vue `filament.pages.access-history`) ; `App\Support\UserAgent` (navigateur, système, robot) ;
  `GeoIp::place()` et `network()` (bases DB-IP des villes et des opérateurs, pour information, jamais pour bloquer) ;
  `acces:noms` (nom de machine, toutes les 5 min). Purge à 12 mois (`model:prune`, 04:40). Tests :
  `AccessHistoryTest`.
- Réglages clé => valeur : `App\Models\AppSetting` (en cache).
- Écrans : Accueil (`Dashboard`, cartes au choix `App\Support\DashboardCards` : une entrée de `CARDS` + une vue `filament/pages/dashboard/<clé>` par carte, disposition dans `users.preferences` « dashboard.cards », mode personnalisation sur place repris de HM ; liens vers la liste filtrée par `Dashboard::tasksUrl()`), Réglages › Sécurité (`Security`), Réglages › Demandes (voir « Demandes de fonctionnalités »),
  Nouveautés (`Changelog`, lit CHANGELOG.md ; depuis la 0.8.10, UN SEUL histogramme « Changements par jour » tiré des
  titres et des rubriques du journal par `App\Support\ChangelogStats` : modifications empilées par rubrique Ajouts /
  Modifications / Corrections / Technique, mises à jour (nombre, types, versions) dans l'en-tête et l'infobulle ; vue `filament.pages.changelog-chart`, classes
  `.lb-day-stack` / `.lb-stk-*` — `.lb-seg` est déjà pris par le sélecteur segmenté).

## Clients et tâches (0.2.0)

- Clients : `App\Models\Client` (nom propre à GAP, `is_internal` pour HC et Nematis, `hm_client_id` unique facultatif).
  Copie des clients de HM : `App\Models\HmClient` (id = id dans HM, `sites` JSON, `missing_since` si disparu),
  remplie par `App\Services\Hm\HmSyncer` (`GET {hm.url}/api/gap/clients`, Bearer ; garde-fou : réponse refusée si
  elle contient moins de la moitié des clients connus, au-delà de 10) ; `hm:sync` à 04:10 (après la lecture de Frontiva par HM
  à 03:50), `hm:sync --cle` lit la clé
  sur l'entrée standard. Réglages `App\Services\Hm\HmSettings` (`hm.url`, `hm.api_key` chiffrée, `hm.last_sync`),
  écran Réglages › Connexions (`App\Filament\Pages\Connections`, clé jamais réaffichée).
- Tâches : `App\Models\Task`, État `App\Enums\TaskState`, Suivi `App\Enums\TaskTrack` (`orderSql()` pour trier les
  groupes), listes modifiables `task_options` (`App\Enums\TaskOptionField` : Type, Action, Canal, Quand ; écran
  Réglages › Listes de valeurs). `closed_at` posé par le modèle quand l'État passe à Terminé, effacé sinon ;
  `created_at` peut être ancien (reprise Notion). Formulaire commun `App\Filament\Support\TaskForm`
  (0.8.9 : encart « Dates et temps » `timeSection()`, classe `gt-time-section` de theme.css posée sur l'enveloppe, la règle
  vise donc `.gt-time-section .fi-section` ; notes liées `note_ids` ; 0.10.4 : section « Saisies de temps » d'une tâche
  existante = composant `App\Livewire\TaskTimeEntries` (table Filament : ajout, Modifier avec `TimeEntryResource::form`,
  Supprimer ; envoie `gap-task-saved`), inclus par `Filament\Schemas\Components\Livewire`).
- Vues (rubrique Tâches, onglets `filament.gap.section-tabs` tirés de `GapNavigation::tabs()`) : Liste
  (`TaskResource`, groupée par Suivi, filtres retenus en session), Kanban (`TaskBoard`, `?par=suivi|etat`, glisser
  = `move()`), Semaine (`TaskWeek`, tâches En production par jour d'échéance, `?du=` ; depuis la 0.8.3 du lundi au vendredi,
  samedi et dimanche ajoutés dans Réglages › Tâches (`TaskSettings`, `App\Support\WeekDays`, réglage `tasks.week_weekend`),
  un jour masqué qui a des tâches s'affiche quand même ; colonne « À planifier » : glisser sur un jour = `moveTo()`,
  échéance + En production, retour dans la colonne = À planifier, sans date (0.8.5) ; plage de dates dans la barre d'outils ; 0.8.7 : en tête de chaque jour, Prévu = somme des
  `planned_minutes` de ses tâches, Saisi = TOUTES les saisies terminées commencées ce jour-là ; 0.16.6, choix de Gérald : « dont X hors prévu »
  (`loggedOutside`) = saisies hors des tâches affichées ce jour). Temps prévu : `tasks.planned_minutes`
  (champ « Temps prévu », lu par `Duration::parse`), affiché « réalisé / prévu » sur les cartes, Terminées (`TasksDone`,
  `?jours=7|30|90`, lead time). Entrée `/taches` (`App\Filament\Pages\Tasks`) = dernière page quittée
  (`users.preferences` `tasks.view` + `tasks.query`, réglages permis par `Tasks::QUERY`, notés par `dehydrate()` de
  chaque vue, 0.8.8). Cartes : vue `filament.gap.tasks.card`, édition par le trait
  `App\Filament\Pages\Concerns\EditsTasks` (`mountAction('editTask', { task })`, `finishTask()`, suppression confirmée
  `deleteTask`, 0.8.6 ; Dupliquer = `duplicateTask()` → `Task::duplicate()`, 0.10.1 ; Semaine : Ctrl ou Alt au dépôt
  = `copyTo()` ; 0.10.2 : chrono ouvert sur la carte par la relation `Task::openTimer` (chargée avec les cartes),
  `toggleTimer()`, arrêt par l'événement `gap-timer-stop` vers `RunningTimer` ; Kanban : ordre par glisser-déposer,
  `TaskBoard::move(id, valeur, ordre)`, rangs `board_order_track` / `board_order_state`, remis à vide par le modèle
  quand la carte change de colonne autrement ; carte `$sortable` = trait d'insertion ; 0.10.3 : même chose dans la
  Semaine, `moveTo/copyTo(id, jour, ordre)` (0 = place de la copie), rang `week_order` remis à vide si échéance ou
  suivi changent ; script commun `filament.gap.tasks.sortable` (`gapSortable()`), rangs par `Task::applyOrder()` ;
  0.10.7 : carte compacte, nom seul dans `.gt-card-main` (son `::after` couvre la carte : clic = fiche), pied
  `.gt-card-foot` = `.gt-card-meta` + `.gt-card-tools` (z-index 1) ; 0.10.8 : `$hideDay` des jours de la Semaine =
  heure seule, `Task::dueTimeLabel()` ; 0.16.3 : promis aujourd'hui et pas en alerte = ambre (`CommitmentPlanner::badge()`, `gt-promise-today`,
  `gt-card-commit-today`, `.gt-day-promised.is-today`), rouge = intenable ou dépassé ; 0.12.8 : nom affiché `Task::cardName()` (préfixe « Client > » retiré), boutons `.gt-card-tools` en
  surimpression au survol (`@media (hover: hover)`, sauf chrono ouvert), 0.16.5 : pictos `.gt-card-info` (résumé, notes liées ;
  charger `notes:id,title` avec les cartes), Semaine : terminées repliées `.gt-done-fold`,
  pastille `.gt-day-promised`, barre `.gt-day-load` = `clientPlanned` (tâches ouvertes de clients externes) / capacité).
- Bons de commande (0.11.0) : copie `hm_orders` (`App\Models\HmOrder`, id = id du projet Frontiva, `hm_client_id`,
  `missing_since` quand il n'est plus actif : jamais supprimé, des tâches peuvent y être liées), remplie par `HmSyncer`
  depuis `bons_de_commande` de chaque client de l'API de HM (1.181.0 : projets Frontiva aux statuts 2, 3 et 4, sans
  montant ; une réponse sans cette clé n'y touche pas). Tâche : `tasks.hm_order_id` (relation `Task::hmOrder`), champ
  « Bon de commande » de la fiche (`TaskForm::orderSelect()` / `orderChoices()` : bons actifs du client + celui déjà lié ;
  choix du client `live()`). Le modèle retire un bon qui n'est pas du client de la tâche (événement `saving`). Carte :
  « BC n° » (`.gt-card-order`). Connecteur Claude : `bon_de_commande` dans `fiche_tache`. Tests `OrdersTest`.
- **Engagements** (0.12.0, demande du 21/12/2026 : « l'élément primordial des tâches ») : `tasks.promised_on` = date
  promise au client, DISTINCTE de `due_on` (jour prévu ; glisser une carte ne change jamais la promesse). Toujours ferme ;
  refusée sans temps prévu (formulaire + `ValidationException` du modèle). Changer une date promise demande un motif
  (`promise_reason`, champ du formulaire non stocké) ; historique `commitment_changes` (`CommitmentChange::label()`).
  L'échéance d'un bon de commande n'est JAMAIS une date promise (décision de Gérald). Calcul commun
  `App\Services\Commitments\CommitmentPlanner` (`current()`, oublié par `forget()` aux changements de tâche, saisie,
  rendez-vous, réglage) : capacité par jour ouvré `Capacity` (réglage `commitments.capacity` : 8 h − 2 h réservées
  (demandes, production, collègues) = 6 h, moins les rendez-vous non liés à une tâche, sauf ceux compris dans les 2 h
  (`reserved_meetings`, par titre : « Point Kanban HC », réunion de production) ; absence = journée entière de l'agenda dont le titre contient « Congés Gérald »
  (`absences`, `CalendarEvent::isAbsence()`) : 0 min, « Absent » dans la Semaine ; décision de Gérald du 23/12/2026, remplace
  les 30 % de production et 30 % de marge ; aujourd'hui moins le temps déjà saisi, l'interne puisant d'abord dans le temps
  réservé ; Serré = moins de 2 h de marge ou d'un quart du reste à faire ; jours ouvrés = ceux de la Semaine, hors fériés `App\\Support\\FrenchHolidays`), faisabilité dans l'ordre des dates
  promises (niveaux `App\Enums\CommitmentLevel` : Dépassé, Intenable, Serré, Tenable ; `overloadMinutes`), « à
  commencer au plus tard » par placement à rebours (dépassés réservés d'abord ; dépassés et intenables exclus,
  « aurait déjà dû commencer », pour ne pas prendre la place des tenables). Écrans : onglet Tâches › Engagements (`TaskCommitments`, premier
  onglet ; liste « À qualifier » = `tasks.to_qualify`, posé par la migration sur les tâches ouvertes qui avaient une
  échéance, levé par une date promise ou « Pas un engagement »), carte d'accueil `commitments` épinglée
  (`DashboardCards::PINNED`, hors personnalisation), bandeau `filament.gap.tasks.commitments-banner` sous les onglets
  Tâches, section « Engagement client » de la fiche (`TaskForm::commitmentSection()`), drapeau et compte à rebours sur
  les cartes, capacité et « Promis » en tête des jours de la Semaine, réglages dans Réglages › Tâches. Claude :
  `promis_au_client_le` et `engagement` dans les tâches. Tests `CommitmentsTest`.
- Engagements 0.12.1 : **date réaliste** `CommitmentPlanner::advise(minutes, date, taskId, saisi)` (simulation en
  mémoire, rien d'enregistré) = première date où la nouvelle promesse tient SANS rendre intenable un autre engagement
  (`breaks`) NI aggraver un engagement déjà en alerte (`worsens`), sur 180 jours ; affichée sous « Promis au client le »
  (`TaskForm::advice()`, rouge si la date choisie pose problème ; avertit, ne bloque pas). **Mesure**
  `App\Services\Commitments\Track` (180 jours) : `record()` = tenus (closed_at ≤ date promise), tenus sans report,
  retard moyen, reports ; `estimates()` = temps saisi ÷ temps prévu des tâches terminées ; `factor()` (≥ 5 tâches,
  entre 1 et 3, réglage `commitments.calibrate`, interrupteur dans Réglages › Tâches) multiplie le temps prévu dans
  `CommitmentPlanner::remaining()`. Bilan en bas de Tâches › Engagements. **Notifications** (`Reminders`) : type
  `commitments` (point du matin 8 h-11 h : J-7, J-3, J-1, jour J, à commencer aujourd'hui) et `commitment_alert`
  (engagement intenable ou dépassé, 7 h-21 h, une fois par tâche, niveau et date promise). **Outil Claude**
  `charge_engagements` (lecture seule ; avec `temps_prevu` et `date` : conseil de date).
- **Reporter** (0.20.0) : `EditsTasks::postponeTaskAction()`, bouton des engagements dépassés ou intenables dans
  `commitments-table` ; date remplie par `advise()`, motif obligatoire, jour prévu déplacé seulement si la case est cochée.
- Saisie rapide : composant `App\Livewire\QuickTask` (crochet BODY_END), ouvert par l'événement Livewire
  `gap-quick-task` : touche N hors d'un champ, ou bouton « Tâche » de la barre du haut (USER_MENU_BEFORE).
- Reprise Notion (une fois) : `App\Services\Notion\NotionImport` + `gap:import-notion fichier [--proposer]
  [--limite=N] [--confirmer]`. Fichier JSON (colonnes + lignes) lu depuis Notion par le connecteur de Claude, gardé
  hors Git dans `storage/app/import/`. Trois temps validés par Gérald : correspondances de clients
  (`correspondances.json`, choix hm / interne / nouveau), essai sur 10 tâches sans écriture, import complet.
  Gardés : date de création, lien Notion (`notion_url`, `notion_id` unique : import relançable sans doublon), LD
  (`notion_lead_time`) ; TT vide.

## Temps passé (0.3.0)

- Saisies : `App\Models\TimeEntry` (table `time_entries` : tâche et/ou client, `started_at`, `ended_at` null tant
  qu'un chrono tourne, `minutes` = durée retenue, `billable`, `source` chrono|manual, `note`). Le client suit celui de
  la tâche (événement `saving`). Touch time = somme des `minutes` (`Task::touchMinutes()`, `withSum('timeEntries',
  'minutes')`) ; lead time = création → clôture, ou → maintenant si ouverte (`Task::leadMinutes()`).
- Chronos : `App\Services\Time\TimeTracker`. Depuis la 0.8.0, PLUSIEURS chronos ouverts à la fois (décision de
  Gérald : ils tournent ensemble et se cumulent dans le touch time) : `open()`, `start()` (renvoie la saisie ; la
  tâche qui a déjà un chrono ouvert le reprend au lieu d'en ouvrir un second), `pause()`, `resume()`,
  `stop(entrée, fin, note)` (en pause : arrêt au début de la pause). Pause : `paused_at` (pause en cours) et
  `paused_seconds` (pauses terminées) retirés de la durée (`TimeEntry::activeSeconds()`). `scopeRunning` /
  `isRunning()` = chrono OUVERT (en marche ou en pause) ; `isPaused()`. `log()` pour la saisie à la main ;
  facturable par défaut sauf client interne ou sans client. Oublié = `TimeEntry::isForgotten()` (en marche depuis plus
  de `gap.timer.forgotten_hours` heures de travail, 4 par défaut, ou ouvert depuis un autre jour, même en pause).
  Barre du haut : `App\Livewire\RunningTimer` (vue `filament.gap.running-timer` + `livewire.running-timer` : le plus
  récent en marche, « +N » déplie tous les chronos ; Pause/Reprendre/Arrêter ; relu toutes les 30 s ; événement
  `gap-timer-changed`).
  Actions communes : `App\Filament\Support\TimeActions` ; cartes : `startTimer()` et action `logTime` du trait
  `EditsTasks`.
- Totaux : `App\Services\Time\TimeStats` (période [du, au[ par `period(semaine|mois|annee)`, `totals()`, `byClient()`,
  `series()`, `flow()` = ratio TT / LD des tâches clôturées dans la période, `forClient()` pour la fiche client).
  Écrans Temps › Totaux (`TimeReport`, `/temps`, `?par=&le=`, unité retenue « time.unit ») et Temps › Saisies
  (`TimeEntryResource`, `/temps/saisies`). Durées : `App\Support\Duration` (`format`, `long`, `parse`).

## Google Agenda (0.4.0)

- Connexion : Réglages › Connexions › « Connecter Google Agenda » (`/agenda/connexion`, `CalendarConnectController`) :
  portée `calendar.events` + accès hors connexion (`access_type=offline`, `prompt=consent`). Même adresse de retour que la
  connexion à GAP (`/auth/google/callback`, sortie du groupe guest) : `GoogleController::callback()` passe la main à
  `CalendarConnectController::finish()` quand la session porte `gap.calendar_connect`. Compte accepté :
  `gap.allowed_email` seulement. Jeton de renouvellement chiffré (APP_KEY) dans `app_settings` `calendar.refresh_token`
  (`App\Services\Calendar\CalendarSettings`), jamais réaffiché. Prérequis côté Google Cloud : API Google Calendar
  activée dans le projet du client OAuth (sinon message « L'API Google Calendar n'est pas activée »).
- API : `App\Services\Calendar\GoogleCalendar` (client HTTP de Laravel, agenda principal `primary`, jeton d'accès en
  cache `calendar.access_token`, erreurs `CalendarException` en français). Faux dans les tests par `Http::fake`.
- Synchronisation `App\Services\Calendar\CalendarSync` :
  - `pull()` : rendez-vous de la fenêtre `window()` (14 jours avant, 120 après) copiés dans `calendar_events`
    (`CalendarEvent`, heures de Paris) ; créneau de tâche déplacé dans Google → tâche déplacée (date, heure, durée) ;
    supprimé dans Google → `calendar_event_id` et `calendar_wanted` vidés, date gardée ; créneau hors fenêtre relu seul.
  - `pushTask()` : tâche `calendar_wanted` + échéance avec heure → événement créé ou mis à jour (`calendar_minutes`,
    60 par défaut ; propriété privée `gap_task`) ; décochée ou sans heure → retiré. Appelé par le job
    `PushTaskToCalendar`, mis en file par l'événement `saved` de `Task` (champs `Task::CALENDAR_FIELDS`) et `deleted`.
    `CalendarSync::$applying` empêche l'écho : un changement venu de Google ne repart pas vers Google.
  - Notifications : `ensureChannel()` ouvre un canal (`events/watch`, 7 jours, renouvelé à moins de 36 h, ancien canal
    fermé ensuite) vers `POST /webhooks/google-agenda` (`GoogleCalendarWebhookController` : identifiant du canal +
    empreinte du jeton, puis job `RefreshCalendar` ; hors CSRF, chemin `webhooks/*` ouvert hors de France). Adresse non
    HTTPS ou `GAP_CALENDAR_PUSH=false` : pas de canal. `agenda:sync [--canal]` toutes les 15 minutes, en secours.
- Affichage : rendez-vous en tête de chaque jour de la vue Semaine (sauf créneaux de tâches, montrés par la carte avec
  l'icône calendrier), « Agenda du jour » sur l'accueil, case « Créneau dans Google Agenda » du formulaire de tâche
  (visible si connecté ; elle rend l'échéance et l'heure obligatoires). Rubrique « Agenda » de la barre retirée.
- Déconnexion (`CalendarSync::disconnect()`) : canal fermé, accès révoqué chez Google, copies locales et liens effacés
  (les événements restent dans Google). Tests `CalendarTest`.

## Connecteur Claude (0.5.0)

- Serveur MCP `App\Mcp\Servers\GapServer` à `https://g.hybride.app/mcp`, sur le modèle de celui de HM :
  `laravel/mcp` ^1.3 + `laravel/passport` ^13.12. `routes/mcp.php` (chargé par `then:` de `bootstrap/app.php`) :
  `Mcp::oauthRoutes()` (découverte `.well-known/oauth-*`, inscription `POST /oauth/register`, 30/min) et
  `Mcp::web('/mcp')` avec `auth:api` (garde passport), `EnsureClaudeAccess` (comptes de `User::canUseConnector()`,
  portée `mcp:use` ; note `mcp.last_call` et le client OAuth de l'appel) et `throttle:mcp` (60/min).
- `App\Providers\ClaudeConnectorServiceProvider` : page de consentement `mcp.authorize`, jeton 1 h, renouvellement
  30 jours. Adresses de retour permises (`config/mcp.php`) : claude.ai, claude.com, http://localhost (Claude Code).
  Connexion : `/oauth/authorize` → connexion Google de GAP si besoin (`redirectGuestsTo`) → consentement.
  Chemins ouverts hors de France : `mcp`, `.well-known/oauth-*`, `oauth/register`, `oauth/token` (Anthropic appelle
  depuis les États-Unis) ; `/oauth/authorize` reste filtré (navigateur de Gérald).
- Clés `storage/oauth-private.key` / `oauth-public.key` : `php artisan passport:keys` une fois sur le serveur,
  `chmod 600`, hors Git (`/storage/*.key`), à sauvegarder à part.
- Adresses du connecteur (0.7.10) : `config('gap.connector_emails')` (`GAP_CONNECTOR_EMAILS`, virgules ;
  gerald.gyss@gmail.com, pour le Claude personnel de Gérald) relient Claude en lecture et en écriture, sans JAMAIS ouvrir
  l'application. `GoogleController::callback()` ne les accepte que depuis `/oauth/authorize` ; le middleware
  `LimitConnectorAccounts` (groupe « web » ET panneau) ferme leur session après l'autorisation, ou dès une autre page.
  « Utiliser une autre adresse » (page de consentement) = `prompt=login` de Passport. Adresse retirée = accès coupé.
- Outils (`App\Mcp\Tools`, base `GapTool` : clés de réponse en français, recherche de client par numéro ou nom sans
  accents, plusieurs → erreur avec la liste) : lecture `lister_taches`, `fiche_tache`, `lister_clients`,
  `temps_passe`, `agenda` (#[IsReadOnly]) ; écriture `creer_tache`, `modifier_tache` (trait `WritesTask` : seuls les
  paramètres donnés changent, chaîne vide = effacer), `saisir_temps` (`TimeTracker::log`), `deposer_compte_rendu`.
  Nouvel outil = classe + `GapServer::$tools` + test dans `ClaudeConnectorTest` (liste des outils comparée).
- Journal : toute écriture appelle `GapTool::record()` → `activity_logs` (`ActivityLog` : agent = paramètre `agent`,
  sinon nom du client OAuth, sinon « Claude » ; action, sujet, résumé, paramètres, client OAuth). Les lectures ne sont
  pas notées. Écran Agents › Journal (`ActivityLogResource`, lecture seule).
- Comptes rendus : `agent_reports` (`AgentReport` : agent, titre, texte Markdown, client, tâche, `read_at`), écran
  Agents › Comptes rendus (`AgentReportResource`, pastille des non lus, lu à l'ouverture ; Markdown nettoyé par
  Filament). La rubrique Agents n'est plus grisée ; le registre des agents viendra en 0.6.0.
- Réglages › Connexions : bloc « Connecteur Claude » (adresse, connexions actives par client OAuth, dernier appel),
  action « Couper Claude » (connexions au choix, une par client OAuth et compte : jetons et renouvellements révoqués). Tests `ClaudeConnectorTest` (parcours OAuth
  complet avec PKCE, clés RSA générées dans le test ; sous Windows, `OPENSSL_CONF` vers `extras/ssl/openssl.cnf` du
  PHP de winget).

## Agents (0.6.0)

- Registre `App\Models\Agent` (table `agents` : name unique, role, client_id, `trigger_id` = « trig_… » tiré de
  l'adresse de lancement par `RoutineTrigger::parseTriggerId()`, `token` cast `encrypted` + `$hidden`, jamais
  réaffiché ni journalisé ; default_text ; `schedule_days` jours ISO 1-7 + `schedule_time` HH:MM heure de Paris ;
  enabled ; `next_run_at` recalculé au `saving` par `nextRunAfter()`). Lancements `App\Models\AgentRun` (trigger
  manual/schedule, status launched/failed/skipped, http_status, session_id/url, error, texte du lancement).
- `App\Services\Agents\RoutineTrigger` : `fire()` (POST `ENDPOINT`, en-têtes Bearer + `anthropic-version` +
  `anthropic-beta`, corps `text` = default_text + texte + rappel « lancement_id = n° » ; garde `HOURLY_LIMIT` 30/h ;
  messages d'erreur en français sans le jeton), `runDue()` (pose l'échéance suivante AVANT de lancer ; retard >
  `LATE_MINUTES` = skipped). Commande `agents:lancer` chaque minute. Tests : `Http::fake()` (jamais d'appel réel).
- Écrans `AgentResource` (`agents/registre`, action `launch`) et `AgentRunResource` (`agents/lancements`, lecture
  seule). `agent_reports.agent_id` / `agent_run_id` posés par `deposer_compte_rendu` (`lancement_id`, sinon agent de même
  nom et son dernier lancement réussi de moins de 24 h sans compte rendu).
- API d'Anthropic expérimentale (doc : platform.claude.com/docs/en/api/claude-code/routines-fire) : aucune lecture du
  résultat, le compte rendu arrive par le connecteur. Le déclencheur s'ajoute sur claude.ai/code/routines (jeton
  affiché une seule fois) ; la tâche planifiée doit avoir le connecteur GAP. Le texte envoyé y arrive dans un bloc
  `<routine-fire-payload>` présenté comme NON FIABLE : la consigne enregistrée doit dire d'en tenir compte
  (`RoutineTrigger::PROMPT_HINT`, à copier depuis le Registre, 0.20.3). Parcours complet vérifié en réel le 01/01/2027.

## Extension Chrome des chronos (0.8.0)

- Dossier `extension/` (Manifest V3, sans build) : `background.js` (service worker : SEUL à parler à GAP, connexion
  OAuth code + PKCE par `chrome.identity.launchWebAuthFlow`, jetons dans `chrome.storage.local`, renouvellement
  unique à la fois, pastille de l'icône relue chaque minute par `chrome.alarms`), `popup.html/css/js` (chronos
  ouverts, Pause/Reprendre, Arrêter avec note et heure de fin si oublié, « Nouveau chrono » par tâche ou par client),
  `options.html` (adresse de GAP, pour un essai en local seulement). Installée « non empaquetée » par Gérald
  (chrome://extensions, mode développeur), depuis le .zip de Réglages › Connexions › « Télécharger l'extension »
  (0.8.1, `ExtensionDownloadController`, route `extension.download`, archive faite à la demande, dossier
  `gap-chronos`). Changer la version de `manifest.json` quand l'extension change (nom du .zip).
- Identifiant FIXE `jcpaiojbipgmhdldalbldmojbjibambc`, tiré de la clé publique `key` du manifeste (ne jamais la
  changer : l'adresse de retour OAuth `https://<id>.chromiumapp.org/` en dépend ; clé privée non gardée, inutile hors
  Chrome Web Store). Client OAuth public FIXE `config('gap.extension.client_id')`, créé par la migration
  `chronos_multiples` ; portée `chrono` (`Passport::tokensCan`).
- API `routes/api.php` (préfixe `/api/extension`, `App\Http\Controllers\Api\ExtensionController`, clés en français) :
  `GET chronos`, `POST chronos` (tache_id ou client_id), `POST chronos/{id}/pause|reprendre|arreter` (note, fin),
  `GET taches?q=&client_id=` (tâches ouvertes), `GET clients?q=`. Middleware `auth:api` + `EnsureExtensionAccess`
  (compte `isAllowed()` SEULEMENT, jeton du client de l'extension ET portée `chrono` ; note `extension.last_call` au
  plus toutes les 5 min) + `throttle:extension` (120/min). Soumise au blocage hors France. Le jeton de l'extension
  n'ouvre pas `/mcp` (portée `mcp:use` exigée), et inversement.
- Consentement : même vue `mcp.authorize`, textes propres à l'extension ; l'adresse du seul connecteur y est refusée.
  Réglages › Connexions : bloc « Extension Chrome » et action « Couper l'extension » (`Connections::extensionConnections()`,
  exclue de `claudeConnections()`). Tests `ExtensionTest` (vérifie aussi que la clé du manifeste donne l'identifiant).

## Mobile et notifications (0.7.0)

- PWA : `public/manifest.webmanifest` (icônes `public/icons/gap-192|512|maskable-512.png`, badge `gap-badge-96.png`
  blanc sur transparent, rendus par ImageMagick sur le serveur (`convert -background none -density 384`, pas de
  `magick`) depuis `favicon.svg`). Icône (0.8.2) : G blanc tracé (arc + barre, sans police) sur framboise #a21968, carré
  arrondi (rx 112 sur 512) ; pleine page pour `gap-maskable-512` et `apple-touch-icon` ; mêmes icônes pour
  `extension/icons`. `public/sw.js` (aucun cache
  sauf `hors-connexion.html` ; push → `showNotification` ; clic → page de la notification, même origine seulement ;
  changer `VERSION` du fichier pour renouveler le cache), balises de `filament.gap.pwa` (HEAD_END) et
  `public/js/gap/pwa.js`. `.htaccess` : type du manifeste, `sw.js` sans cache.
- Web Push : `minishlink/web-push` ^11 (Guzzle 8 par php-http/discovery). Clés VAPID `App\Services\Push\PushKeys`
  (app_settings `push.vapid`, privée chiffrée par APP_KEY, jamais affichée ; changer les clés = réabonner les
  appareils). Sous Windows, la création des clés demande `OPENSSL_CONF` (comme les tests du connecteur).
  Abonnements `App\Models\PushSubscription` (empreinte de l'endpoint, routes `push.subscribe` / `push.unsubscribe`
  pour le compte connecté, `public/js/gap/push.js`), envoi `PushSender` (expiré 404/410 = supprimé ; faux dans les
  tests : `FakePushSender`), `Notifier::notify(type, clé, titre, texte, url)` (types `Notifier::TYPES`, réglage
  `push.types`, clé unique dans `sent_notifications` = jamais deux fois ; textes courts, jamais le contenu d'un
  compte rendu). Rappels `Reminders` (due 30 min, late de 8 h à 11 h, timer `TimeEntry::isForgotten`, un par chrono oublié) par
  `notifications:envoyer` toutes les 5 min ; compte rendu par `AgentReport::created` → job `NotifyAgentReport`.
- Écran `App\Filament\Pages\NotificationSettings` (`reglages/notifications`). iPhone : notifications seulement dans
  GAP installé (iOS 16.4+).

## Notes clients (0.7.8)

- Historique des interventions sur la fiche client (`ViewClient` : action d'en-tête `newNote` = lien vers la page
  Nouvelle note avec `?client=` ; `deleteNote` par `mountAction(…, { note: id })`, note cherchée parmi celles du client
  seulement ; vue `filament.pages.client-note` (titre et crayon = lien vers la page de la note), les 10 dernières
  visibles, les autres repliées).
- **Page de note façon Notion (0.9.0, décisions de Gérald du 20/12/2026 : propriétés en bande repliable EN HAUT, gestes
  de Notion livrés d'emblée)** : `CreateClientNote` (`/notes/nouvelle`, `?client=` prérempli par le `default()` du
  champ) puis `EditClientNote` (`/notes/{record}`, largeur 5xl, titre dans le formulaire, `getHeading()` vide).
  Formulaire `ClientNoteForm::components()` : titre sans cadre (`.gn-page-title`), section repliable « Propriétés »
  (`persistCollapsed`, client, tâches liées (0.9.1 : désactivé sans client, tâches ACTIVES du client + celles déjà
  liées), date), éditeur sur fond blanc (`.gn-page-editor`), section Documents (0.9.1 : liste
  `filament.notes.documents` avec aperçu des images, Ouvrir = route `notes.file`, Retirer = `removeDocument()`, puis
  champ `new_attachments` / `new_attachment_names` fusionné dans `attachments` par `ClientNoteForm::mergeNewDocuments()`
  avant création et avant chaque enregistrement ; la zone d'ajout est vidée après).
  Tâches liées chargées par `mutateFormDataBeforeFill()` (sinon l'enregistrement les efface).
- Enregistrement automatique : vue `filament.notes.autosave` (`$wire.$watch('data')`, 1,5 s, compare au dernier envoi)
  → `EditClientNote::autosave()` (empreinte `savedHash` : rien n'est réécrit sans changement ; `saveFailed` /
  `savedAt` affichés dans le sous-titre). PIÈGE : quand la structure du texte change, Livewire remplace tout `data` à
  la réponse et l'éditeur de Filament recharge le texte ENVOYÉ (frappe perdue, curseur déplacé). La vue le neutralise
  par `Livewire.hook('commit')` : `shouldUpdateState = false` avant la réponse, puis l'état reprend le contenu réel de
  l'éditeur (`.tiptap.editor.getJSON()`). Vérifié dans Chromium (frappe pendant l'aller-retour).
- Éditeur : `App\Support\NoteEditor\NoteEditorPlugin` (à passer AUSSI au rendu : `ClientNote::bodyHtml()`) charge
  `public/js/gap/notes-editor.js`, compilé depuis `resources/js/notes-editor/index.js` par `npm run build` (esbuild,
  `package.json` ; fichier produit versionné, rien à compiler sur le serveur). Contenu : TaskList / TaskItem (absents de
  l'éditeur de Filament), menu « / » (commandes cachées si l'éditeur ne les connaît pas), poignée de déplacement (dépôt
  entre deux blocs de premier niveau par transaction, ligne `.gn-drop-line`), barre de sélection. PIÈGE : `.fi-prose`
  donne une marge haute aux enfants de l'éditeur ; la poignée et la ligne (en absolu) la perdent par `margin: 0 !important`.
  Survol surveillé sur toute la zone `.fi-fo-rich-editor-content` (marge de gauche comprise, 0.9.2), pas seulement sur le texte. AUCUN import de
  ProseMirror dans l'extension (deux copies de la bibliothèque coexistent) : tout passe par les commandes de l'éditeur.
  Côté serveur : `TaskList` de tiptap-php et `App\Support\NoteEditor\TaskItem` (lit `data-checked`) ;
  `AppServiceProvider` autorise `data-checked` sur `li` dans le nettoyage du HTML (la case de lecture est dessinée en CSS).
- Images du texte : `fileAttachments` sur le disque privé (`notes/{client}/images`, 10 Mo, images seules), adresses
  temporaires signées (`storage.local`, disque `local` avec `serve`), refaites à chaque affichage. Chemins lus dans
  `data-id` (`ClientNote::imagePaths()`), effacés quand ils quittent le texte ou avec la note.
- Banc d'essai navigateur (hors dépôt) : `php -S … -t public` avec un routeur qui ajoute `/_login`, base SQLite jetable
  (`DB_DATABASE`), `GAP_ALLOWED_EMAIL` du compte d'essai ; scripts Playwright du dépôt HM (`node_modules/playwright`).
  Le `dragTo` de Playwright ne simule pas la poignée : glisser avec `mouse.down/move/up`.
- `App\Models\ClientNote` (table `client_notes` : client, tâches liées (0.8.9 : table `client_note_task`, plusieurs à plusieurs ;
  `ClientNote::tasks()` / `Task::notes()`, champs `task_ids` / `note_ids` enregistrés par l'événement saved), `occurred_on`, titre, `body` HTML de
  l'éditeur, `attachments` chemins + `attachment_names` chemin => nom d'origine). Affichage par `bodyHtml()`
  (`RichContentRenderer::toHtml()`, nettoyé). Formulaire `App\Filament\Support\ClientNoteForm` (contenu obligatoire
  sauf si un document est joint).
- Rubrique Notes (0.7.9, picto entre Clients et Temps) : `App\Filament\Resources\ClientNotes\ClientNoteResource`
  (`/notes`, `ManageClientNotes`) : toutes les notes, recherche titre + contenu + client, filtres client / période /
  documents, regroupement par mois ou client, lecture `filament.notes.read` (bouton « Ouvrir la note »), « Ouvrir » et
  « Nouvelle note » mènent aux pages de note (0.9.0). Favoris (0.10.5) : `favorited_at`, `ClientNote::toggleFavorite()`
  (écrit par `toBase()->update()` : un favori ne touche ni `updated_at` ni les événements), colonne étoile `favorite`
  de la table, action `favorite` de `EditClientNote` (classe `.gn-favorite.is-on`), onglets `toutes` / `favoris` de
  `ManageClientNotes` ; carte d'accueil `favorite_notes` (0.10.6). Styles `.gn-*` dans `theme.css` (partagés avec la fiche client).
- Documents : disque privé `local` (`storage/app/private/notes/{client}`), jamais servis directement ; route
  `notes.file` (`ClientNoteFileController`, compte autorisé, nom d'origine, PDF et images ouverts dans le navigateur).
  Fichier retiré ou note supprimée = fichier effacé (événements du modèle). Taille : `ClientNote::MAX_KB` (20 Mo),
  ramenée aux limites PHP réelles (`uploadLimitKb()`, affichée sous le champ) ; `config/livewire.php` (envois
  temporaires 20 Mo) suit. Limites PHP : `.user.ini` IGNORÉ par o2switch (retiré en 0.8.0) ; réglées pour tout le compte
  par `selectorctl --version=8.3 --add-options=upload_max_filesize:32M,post_max_size:64M` (14/12/2026, GAP + HM).

## Projets (0.13.0)

- Décisions de Gérald (23/12/2026) : un projet = TOUJOURS un seul client ; créé à la main, bon de commande facultatif ;
  on peut le terminer avec des tâches ouvertes (avertissement, tâches inchangées).
- `App\Models\Project` (table `projects` : client, `hm_order_id`, nom, statut `App\Enums\ProjectStatus` (À venir, En
  cours, En pause, Terminé), `starts_on`, `ends_on` = fin prévue, repère interne, JAMAIS une date promise, description).
  `tasks.project_id` et `client_notes.project_id` : un seul projet, facultatif. Au `saving`, tâche et note perdent un
  projet qui n'est pas de leur client (une tâche sans client prend celui du projet). Client du projet verrouillé dès
  qu'une tâche ou une note est liée (`hasLinks()`). Projet supprimé = tâches et notes détachées (clé étrangère).
- Rubrique Projets : `App\Filament\Resources\Projects\ProjectResource` (`/projets`, onglets
  Ouverts / Terminés / Tous) et page `ViewProject` (vue `filament.pages.project-view` : avancement, temps, engagements,
  tâches, notes ; actions `newTask`, `attach`, `finish`, `reopen`, `detachTask()`, `detachNote()` ; « Nouvelle note » =
  `/notes/nouvelle?projet=`). Champ « Projet » des fiches tâche et note : `Project::choices()` (projets ouverts du
  client + celui déjà lié ; caché s'il n'y en a pas). Corbeille d'une note : trait `DeletesNotes`, partagé avec la fiche
  client. 0.13.1 : nom du projet sur les cartes (`.gt-card-project`, pas sur la page du projet ni sur une carte
  terminée ; charger `project` avec les cartes), colonne, groupe et filtre Projet de la Liste, filtre `?projet=` du Kanban
  (`TaskBoard::projectChoices()`), bloc Projets de la fiche client, « Nouveau projet » de la fiche client = `/projets?action=create&actionArguments[client]=`,
  avancement `Project::withProgress()` / `progressLabel()`. Connecteur Claude : `lister_projets`, `projet_id` dans
  `lister_taches` (filtre), `creer_tache` et `modifier_tache` (0 = retirer ; projet d'un autre client = erreur). `$detachable` des vues de carte et de note = bouton « Retirer du projet ». Tests `ProjectsTest`.

- Liens et documents (0.14.0, sans passer par une note) : `App\Models\ProjectDocument` (table `project_documents` : `url`
  http(s) seulement, `normalizeUrl()`, OU `path` sur le disque privé, `projets/{projet}`), trait `ManagesProjectDocuments`
  de `ViewProject`, route `projects.file`. Mêmes types et taille que les notes ; `App\Support\PrivateFile` sert les deux.
  Fichier effacé avec le document, le projet ou le client (`deleting` de `Project` et `Client`, un par un).

## Objectifs (0.16.0)

- Décisions de Gérald (23/12/2026) : un objectif n'a PAS de client et peut en concerner plusieurs ; aucun temps réservé
  (le calcul du temps disponible ne change pas) ; la date visée `target_on` n'est jamais une date promise.
- `App\Models\Objective` (table `objectives` : nom, `outcome` = résultat attendu, statut `App\Enums\ObjectiveStatus`).
  `projects.objective_id` et `tasks.objective_id`, facultatifs. Une tâche suit l'objectif de SON PROJET ; le sien ne compte
  que si le projet n'en a pas : toujours passer par `Task::forObjective($id)` / `Objective::allTasks()`, jamais par la
  seule colonne. Objectif supprimé = projets et tâches détachés (clé étrangère).
- Rubrique Objectifs : `ObjectiveResource` (`/objectifs`), page `ViewObjective` (vue
  `filament.pages.objective-view` ; actions `newTask`, `attach`, `achieve`, `reopen`, `detachTask()`, `detachProject()`).
  Champ « Objectif » des fiches projet et tâche : `Objective::choices()`. Tests `ObjectivesTest`.
- 0.16.1 : `Task::effectiveObjective()` / `Task::OBJECTIVE_SQL` (colonne, groupe et filtre de la Liste), `?objectif=` du
  Kanban, carte d'accueil `objectives` (temps de la semaine, `isIdle()` = en cours sans activité depuis 14 jours : temps
  saisi, tâche créée ou terminée). Connecteur Claude : `lister_objectifs`, `objectif_id` dans `lister_taches`,
  `creer_tache`, `modifier_tache` (0 = retirer ; erreur si le projet de la tâche a déjà un objectif).

## Statistiques (0.17.0)

- Décisions de Gérald (28/12/2026) : une rubrique UNIQUE (pas un onglet par rubrique), pour les rubriques de GAP seulement
  (pas les données de HM) ; accès, notifications et demandes laissés de côté. Temps › Totaux et le bilan des Engagements
  restent à leur place.
- Un onglet = une page `App\Filament\Pages\Stats\…` (base `StatsPage`) + un rapport `App\Services\Stats\…` (base
  `Report` : `kpis()`, `blocks()` barres ou tableau, `since()` = première donnée). Vue commune `filament.pages.stats`,
  styles `.gs-*`. Nouvel onglet : les deux classes + `GapNavigation` + `StatsTest`.
- `Period` : période en cours comparée à la précédente ARRÊTÉE À LA MÊME DATE. Pas d'écart si la période précédente n'est
  pas couverte (`comparable()`) ; taux en % à partir de `Track::MIN_TASKS` éléments (`rate()`). Unité retenue
  `stats.unit` (compte), jour `stats.day` (session).
- Un même chiffre = un seul calcul : `TimeStats`, `Track::closedBetween()` + `recordOf()` / `estimatesOf()`,
  `TimeEntry::isOutsidePlan()` (« hors prévu », aussi pour la Semaine).
- `TaskSnapshot` (`task_snapshots`, `stats:releve` à 23:50) : stock de tâches de chaque soir, impossible à recalculer après
  coup.
- 0.17.1 : Engagements (`CommitmentStats`), Projets et objectifs (`ProjectStats` ; `Project::lastActivity()` / `isIdle()`, 14 jours
  comme `Objective`), Clients (`ClientStats`, tri `?tri=` par `StatsPage::prepare()`).
- 0.17.2 : Agenda (`AgendaStats` : chevauchements comptés une fois, part des jours ouvrés hors fériés et absences), Notes
  (`NoteStats`), Agents et Claude (`AgentStats`, onglet masqué si `hasData()` est faux). Outil Claude `statistiques`
  (`StatistiquesTool::REPORTS`, lecture seule) : mêmes rapports, donc mêmes chiffres que l'écran.
- Barres : couleurs `--gs-1` à `--gs-3` vérifiées (daltonisme, contraste) ; une seule grille (subgrid) pour garder la même
  échelle sur toutes les lignes.

## Demandes de fonctionnalités (0.8.11)

- Idées d'évolution de GAP LUI-MÊME (décision de Gérald du 20/12/2026 : ni demandes de clients, ni lien avec les tâches),
  déposées par Gérald ou par Claude. `App\Models\FeatureRequest` (table `feature_requests` : titre, détails, `section`
  = clé de `GapNavigation` + admin + mobile / extension / connector / general (`FeatureRequest::sections()`),
  `priority` 1-3 (`PRIORITIES`), `author`, `source` app|claude, `target_version`, `delivered_version`,
  `rejection_reason`, dates d'étape). Statuts `App\Enums\RequestStatus` : Demande → Acceptée → En cours → Livrée, ou
  Refusée (motif obligatoire). `stampSteps()` (au `saving` quand le statut change) date chaque étape, garde une date
  déjà posée ; Rouvrir (→ Demande) efface dates, version livrée et motif.
- Écran Réglages › Demandes (`FeatureRequestResource`, `/demandes`, `ManageFeatureRequests` : onglets `STATUS_TABS`,
  `?tab=ouvertes|a-trier|acceptees|en-cours|livrees|refusees|toutes`), fiche `filament.requests.read` (classes `.gr-*`),
  lien direct `FeatureRequest::url()`. Formulaire commun `App\Filament\Support\FeatureRequestForm`.
- Bouton « Idée » (ampoule, USER_MENU_BEFORE, vue `filament.gap.quick-idea-button`) : événement `gap-quick-idea` avec
  la rubrique de l'écran (`GapNavigation::currentKey()`) → `App\Livewire\QuickIdea` (BODY_END, `filament.gap.quick-idea`).
- **Livraison par le journal** : « demande n° X » (ou « demandes n° X et Y ») dans la section d'une version de
  CHANGELOG.md → `App\Support\ChangelogDeliveries` (`PATTERN`, version = la plus ancienne qui cite) ; commande
  `demandes:livrer` toutes les 10 min et en fin de `deploy/deploy.sh`. Ne citer ainsi une demande QUE dans la version
  qui la livre, jamais en exemple. Nouveautés : ancre `#v0-8-11` par version (`Changelog::anchorVersions()`), numéros
  cités en lien vers la demande (`Changelog::linkRequests()`).
- Connecteur Claude : `lister_demandes` (lecture, ouvertes par défaut) et `creer_demande` (journal `request_created`).
- 0.8.12 : idée de source claude → notification `request` (job `NotifyFeatureRequest`, `Reminders::request()`) ; carte
  d'accueil `requests` « Idées à trier » (vue `dashboard/requests`, dans `DashboardCards::DEFAULT`).
- Tests `FeatureRequestsTest`, et `ClaudeConnectorTest::test_claude_lists_and_files_requests_for_gap`.

## Secrets

- Jetons Google, clés OAuth du connecteur Claude (fichiers `storage/oauth-*.key`), jetons des déclencheurs Claude, clé de l'API HM, accès WhatsApp : chiffrés en base, jamais
  réaffichés après la saisie. Le `.env` de production n'existe que sur le serveur (`chmod 600`) ; jamais dans Git,
  jamais affiché. Le `.env` local pointe vers SQLite (pas vers la production).

## Tests

- `php -d memory_limit=1G vendor/bin/phpunit` (SQLite en mémoire). `tests/TestCase.php` coupe le blocage hors France ;
  les tests du blocage le remettent et remplacent `GeoIp` par un faux (`Tests\Support\FakeGeoIp`).
- `vendor/bin/pint` seulement sur les fichiers modifiés.

## Déploiement (o2switch)

- Dépôt : `geraldhybride/gap` (privé, branche `master`), compte GitHub PRO `geraldhybride` (décision du 12/12/2026 :
  sous ce compte, pas dans l'organisation hybrideconseil). Depuis le PC : alias SSH `github-geraldhybride`
  (`origin` = `github-geraldhybride:geraldhybride/gap.git`), clé dédiée, commits signés `gerald@hybride-conseil.fr`
  (réglé dans `.git/config` de ce dépôt seulement). Ne jamais utiliser les comptes ni les clés de HM ou personnels.
- Serveur : alias SSH `g.hybride.app` (même compte cPanel que HM). Application dans `~/g.hybride.app/gap`, racine web
  du domaine = `~/g.hybride.app/gap/public`. Ne jamais toucher à `~/hybride.app` (HM) ni à `~/deploy.sh` (celui de HM).
- Mise en ligne : commit + push, puis `ssh g.hybride.app ~/g.hybride.app/deploy.sh` (script : `deploy/deploy.sh`).
- Cron : `schedule:run` chaque minute avec `/opt/alt/php83/usr/bin/php`. Toujours `withoutOverlapping(n)` AVEC une durée
  (sans elle, verrou de 24 h si le processus est tué).
- Une seule définition (0.21.2) : tâches terminées = `Task::finished()` (`closed_at`, gardé à l'archivage), en attente =
  `Task::waiting()`, minutes de rendez-vous = `CalendarEvent::busyMinutes()`, adresse d'une fiche = `Task::path()`.
  Réglages lus par `Cache::memo()`. `.htaccess` : cache d'un an pour un fichier statique dont l'adresse porte `v=`.
- En-têtes de sécurité (0.21.1) : middleware global `SecurityHeaders` ; les images ne viennent que de GAP et de Google
  (`img-src`) : toute nouvelle source d'images s'y ajoute. HTTPS forcé dans `public/.htaccess`.
- Texte écrit par un agent et affiché en Markdown : toujours `App\Support\SafeMarkdown::html()`, jamais `->markdown()`.
- Connexions OAuth : `connexions:purger` chaque nuit ; limites d'enregistrement dans `ClaudeConnectorServiceProvider`.
- Sauvegarde (0.21.0) : `sauvegarde:base`, chaque nuit, dans `~/g.hybride.app/sauvegardes` (`config('gap.backup')`, 30 jours,
  droits 600) ; état dans Sécurité (AppSetting `backup.last`).

## Conventions

- Textes, libellés, commentaires et docs en français ; dates au format français.
- Versions en 0.x jusqu'à la mise en service (0.Y.0 = étape Y du cahier des charges, Z = correctif). À chaque mise en
  ligne : `VERSION` (« GAP X.Y.Z (date) », lu par `App\Support\AppVersion`) et entrée en tête de `CHANGELOG.md`,
  titre « ## X.Y.Z — 12 décembre 2026 à 22 h 25 » (heure RÉELLE de mise en ligne, lue avec `date`).
- Toute modification de schéma passe par une migration.
- Ne pas coder d'adresse en dur : `Page::getUrl()`, `route()`.
