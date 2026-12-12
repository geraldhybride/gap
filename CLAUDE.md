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
  revérifie l'adresse. Pas de mot de passe. Identifiants OAuth : `GOOGLE_OAUTH_CLIENT_ID/SECRET`, retour
  `/auth/google/callback`.
- Blocage hors France : middleware GLOBAL `App\Http\Middleware\RestrictToFrance` (prepend dans `bootstrap/app.php` :
  Filament n'utilise pas le groupe « web »). Pays de `config('gap.country_filter.countries')` (FR) d'après
  `App\Services\Security\GeoIp` (`storage/app/geoip`, `geoip:update` le 5 du mois). Chemins ouverts :
  `RestrictToFrance::OPEN_PATHS` (up, acces-secours, webhooks, mcp et OAuth du futur connecteur Claude). Adresses
  privées : toujours ouvertes. Base absente : rien n'est bloqué (signalé à l'écran Sécurité). Secours SSH :
  `php artisan gap:filtre etat|on|off|lien`.
- Lien de secours : `App\Services\Security\TemporaryAccess` (empreinte du secret dans `app_settings`
  `security.bypass`, route `access.bypass` `/acces-secours/{jeton}`, 10 minutes pour l'adresse, utilisations notées).
- Réglages clé => valeur : `App\Models\AppSetting` (en cache).
- Écrans : Accueil (`Dashboard`, avancement des étapes `Dashboard::STEPS`), Réglages › Sécurité (`Security`),
  Nouveautés (`Changelog`, lit CHANGELOG.md).

## Secrets

- Jetons Google, jetons des déclencheurs Claude, clé de l'API HM, accès WhatsApp : chiffrés en base, jamais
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
- Cron : `schedule:run` chaque minute avec `/opt/alt/php83/usr/bin/php`.

## Conventions

- Textes, libellés, commentaires et docs en français ; dates au format français.
- Versions en 0.x jusqu'à la mise en service (0.Y.0 = étape Y du cahier des charges, Z = correctif). À chaque mise en
  ligne : `VERSION` (« GAP X.Y.Z (date) », lu par `App\Support\AppVersion`) et entrée en tête de `CHANGELOG.md`,
  titre « ## X.Y.Z — 12 décembre 2026 à 22 h 25 » (heure RÉELLE de mise en ligne, lue avec `date`).
- Toute modification de schéma passe par une migration.
- Ne pas coder d'adresse en dur : `Page::getUrl()`, `route()`.
