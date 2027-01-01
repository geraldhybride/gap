# Journal des modifications

GAP (« Gérald App ») : poste de pilotage personnel de Gérald pour son activité chez Hybride Conseil.

## 0.21.3 — 1er janvier 2027 à 19 h 16

### Modifications
- **Sécurité** : la liste des derniers événements est retirée ; le résumé reste, et le détail est dans Historique des accès.

### Technique
- Feuille de style allégée de plus de moitié (styles d'Hybride Manager jamais utilisés par GAP), sans changement d'apparence.
- Code de la reprise Notion retiré, la reprise étant terminée : les tâches gardent leur lien Notion.
- Requêtes et formulaires recopiés regroupés, code inutilisé retiré, documentation interne mise à jour.

## 0.21.2 — 1er janvier 2027 à 19 h 02

### Modifications
- **Accueil et écrans plus rapides** : les réglages sont lus une fois par page (trois fois moins de requêtes sur l'accueil) ;
  styles et scripts gardés par le navigateur.
- **Google Agenda** : les anciennes tâches terminées ne sont plus relues une par une.
- **Tâches** : nouveaux filtres « Aujourd'hui et en retard », « 7 prochains jours » et « En attente (état ou suivi) ».

### Corrections
- **Accueil** : « Voir les tâches » ouvre exactement la liste annoncée par la carte (à faire, 7 prochains jours, en attente) ;
  le délai moyen s'écrit en jours, comme dans les Statistiques.
- **Engagements** : deux rendez-vous qui se chevauchent ne sont plus comptés deux fois dans la capacité.
- **Statistiques et engagements** : une tâche terminée puis archivée reste comptée, avec sa date de fin.
- **Notifications** : un envoi impossible est réessayé au passage suivant.
- **Claude** : plus de temps saisi à une date à venir.

## 0.21.1 — 1er janvier 2027 à 18 h 42

### Modifications
- **Autorisation d'une connexion Claude** : la page montre l'adresse de retour et la date d'enregistrement, pour repérer une
  demande que vous n'avez pas lancée.
- **Agents, Journal** : une tâche modifiée par Claude garde ses anciennes valeurs (« avant : echeance »…), pour revenir en arrière.

### Corrections
- **Comptes rendus des agents** : mise en forme et liens seulement ; plus d'image distante ni de mise en page libre, qu'une
  page web piégée aurait pu utiliser pour faire sortir des données.
- **HTTPS obligatoire** et en-têtes de sécurité sur toutes les pages (affichage dans un autre site refusé, images limitées à GAP).
- **Connexions Claude** : enregistrements limités à 10 par jour et par adresse ; jetons expirés et connexions jamais
  autorisées effacés chaque nuit. L'extension Chrome reste limitée aux chronos.

## 0.21.0 — 1er janvier 2027 à 18 h 37

### Ajouts
- **Sauvegarde de la base** chaque nuit à 3 h 20, gardée 30 jours sur le serveur. La date de la dernière s'affiche dans
  Sécurité, en rouge si elle a échoué ou date de plus de 36 heures.

### Corrections
- **Liens vers une tâche terminée** : la fiche s'ouvre depuis la recherche, les Statistiques ou Claude, même quand la liste
  ne montre pas la tâche. Même correction pour une demande livrée.
- **Agenda** : une tâche déplacée dans GAP ne revient plus à son ancienne date quand Google Agenda est relu avant l'envoi
  du changement ; un envoi qui a échoué est relancé.
- **Extension Chrome** : l'heure de fin corrigée d'un chrono oublié est enregistrée à l'heure de Paris (la durée était juste).
- **Tâches de fond** : une commande interrompue par l'hébergeur ne bloque plus la file, les agents ou les notifications
  pendant 24 heures, mais 10 à 60 minutes au plus.

## 0.20.3 — 1er janvier 2027 à 17 h 24

### Ajouts
- **Agents, Registre** : une phrase à copier dans la consigne de chaque tâche planifiée de claude.ai. Sans elle, l'agent
  peut ignorer le texte envoyé par GAP et le numéro de son lancement.

### Technique
- Parcours complet vérifié en réel : agent lancé depuis GAP, compte rendu déposé et rattaché à son lancement en
  13 secondes (demande n° 3).

## 0.20.2 — 29 décembre 2026 à 22 h 45

### Corrections
- **Sécurité** : bibliothèques mises à jour pour corriger les failles connues. GAP n'était pas concerné par la faille
  critique de Livewire 4 annoncée le 29/12/2026.

### Technique
- Filament 4.17.7, Laravel 13.49.0, Livewire 3.8.15, Symfony 7.4.27, Guzzle 8.9.1 ; `composer audit` ne signale plus rien.

## 0.20.1 — 29 décembre 2026 à 17 h 03

### Modifications
- **Historique des accès classé par date**, le plus récent en haut. Le classement par pays reste disponible avec
  « Grouper par » au-dessus du tableau.

## 0.20.0 — 29 décembre 2026 à 16 h 54

### Ajouts
- **Engagements, bouton « Reporter »** sur chaque engagement dépassé ou intenable : la fenêtre propose directement la
  première date tenable, à garder ou à changer, et demande le motif. Une case permet de prévoir aussi la tâche ce jour-là.
  Présent dans Tâches › Engagements, la fenêtre « Voir les engagements » et la fiche d'un projet.

## 0.19.1 — 29 décembre 2026 à 16 h 18

### Corrections
- **Statistiques › Engagements** : le graphique écrit « 3 sur 4 » (tenus sur terminés) au lieu de « 3 / 4 », qui se lisait
  comme 4 retards. Le détail du chiffre « Engagements tenus » ne le répète plus.
- **Statistiques › Tâches** : l'avertissement précise que les tâches créées avant le début des données viennent de la
  reprise de Notion.

## 0.19.0 — 29 décembre 2026 à 16 h 09

### Ajouts
- **Réglages › Historique des accès, « Détail »** : toutes les tentatives d'une adresse IP, une par une, sur 12 mois. En tête,
  le lieu approximatif, l'opérateur ou l'hébergeur, le nom de machine, la première et la dernière fois, le nombre de
  tentatives. Chaque ligne se déplie : adresse demandée et paramètres, page d'origine, navigateur, système, appareil, robot
  reconnu, langues, relais, données techniques.
- Tableau : ville, opérateur et navigateur (ou robot) de chaque accès.

### Modifications
- Les accès refusés hors de France sont gardés **un par un** (jusqu'à 500 par adresse et par jour), et plus seulement
  comptés par heure. Les refus plus anciens restent en une ligne par heure.

### Technique
- Jamais gardés : cookies, contenu des formulaires, codes et jetons.
- Bases DB-IP des villes et des opérateurs, lues sur le serveur ; `acces:noms` cherche les noms de machine.

## 0.18.1 — 29 décembre 2026 à 15 h 59

### Modifications
- **Réglages › Historique des accès** : le tableau est rangé par pays, dans l'ordre de la carte (le plus de tentatives
  d'abord), avec une ligne bien visible par pays, à replier d'un clic. 50 lignes par page.

## 0.18.0 — 29 décembre 2026 à 15 h 55

### Ajouts
- **Réglages › Historique des accès** : carte du monde des tentatives de connexion, avec une bulle par pays (plus elle est
  grande, plus il y a eu de tentatives), pleine si au moins un accès a été accepté, creuse si tout a été refusé. Le détail
  s'affiche au survol, les principaux pays à côté. La carte suit l'onglet et les filtres du tableau.

### Technique
- Fond de carte Natural Earth hébergé dans GAP : rien n'est demandé à un service extérieur.

## 0.17.3 — 28 décembre 2026 à 20 h 43

### Modifications
- Menu : la rubrique **Statistiques** passe après **Clients**, en dernière position.

## 0.17.2 — 28 décembre 2026 à 19 h 46

### Ajouts
- **Statistiques › Agenda** : heures de rendez-vous, part de la journée de travail, réunions de production, jours d'absence,
  rendez-vous qui prennent le plus de temps.
- **Statistiques › Notes** : nombre par période et par client, part avec un document ou liée à une tâche.
- **Statistiques › Agents et Claude** : écritures de Claude, lancements, échecs, comptes rendus.
- **Connecteur Claude** : outil `statistiques` (lecture seule), pour demander ces chiffres à Claude.

## 0.17.1 — 28 décembre 2026 à 19 h 46

### Ajouts
- **Statistiques › Engagements** : tenus, tenus sans report, retard moyen, engagements pris, reports avec leurs motifs, par
  client. Le bilan des 180 derniers jours reste dans Tâches › Engagements.
- **Statistiques › Projets et objectifs** : avancement, temps passé et prévu, temps de la période, dates dépassées, sans
  activité depuis 14 jours.
- **Statistiques › Clients** : temps, part facturable, tâches, engagements et notes de chaque client, dans un tableau à trier
  par colonne.

### Technique
- `Project::lastActivity()` et `isIdle()`, même règle que les objectifs.

## 0.17.0 — 28 décembre 2026 à 19 h 46

### Ajouts
- **Rubrique « Statistiques »**, après Temps : par semaine, mois ou année, avec l'écart par rapport à la période précédente
  arrêtée à la même date. La période choisie reste la même d'un onglet à l'autre.
  - **Vue d'ensemble** : temps saisi, part facturable, tâches créées et terminées, délai moyen, engagements tenus, retards
    et Inbox.
  - **Tâches** : créées et terminées, ouvertes et en retard, répartition par client, type et canal, les 10 tâches ouvertes
    les plus anciennes.
  - **Temps** : prévu et saisi, part hors prévu, temps réel face aux estimations, répartition par client.
- **Relevé quotidien** du nombre de tâches ouvertes, en retard, dans l'Inbox et promises : l'évolution commence à cette
  version.

### Modifications
- **Onglets des rubriques** : sur petit écran, la barre défile et montre toujours l'onglet affiché.

### Technique
- `App\Services\Stats` (`Period`, `Report`), table `task_snapshots`, commande `stats:releve` à 23 h 50.
- `TimeEntry::isOutsidePlan()` : règle « hors prévu » commune à la Semaine et aux Statistiques.

## 0.16.6 — 28 décembre 2026 à 18 h 27

### Modifications
- **Semaine** : « Saisi » garde tout le temps saisi dans la journée et précise la part passée hors des tâches de ce jour :
  « Saisi 6 h 00, dont 2 h 00 hors prévu » (demande n° 2).

### Technique
- Test de la dernière page de Tâches quittée : date fixée, il échouait la semaine du 28 décembre.

## 0.16.5 — 24 décembre 2026 à 14 h 43

### Ajouts
- **Cartes des tâches** : au survol, un symbole indique un résumé rempli et un autre les notes liées (avec leur nombre
  s'il y en a plusieurs). L'infobulle donne le texte du résumé ou les titres ; un clic ouvre la note ou la fiche.

## 0.16.4 — 24 décembre 2026 à 11 h 20

### Modifications
- **Accueil** : dans la carte « Engagements », l'étiquette « Aujourd'hui » est en ambre, comme sur les cartes de tâches.

### Technique
- `CommitmentPlanner::badge()` : couleur de l'étiquette d'un engagement, commune à l'accueil et aux cartes.

## 0.16.3 — 24 décembre 2026 à 10 h 00

### Modifications
- **Engagements du jour plus visibles** dans la Semaine, le Kanban et la fiche client : étiquette « Aujourd'hui » et
  liseré de la carte en ambre, comme la pastille « N promis » du jour dans la Semaine. Le rouge reste réservé aux
  engagements intenables ou dépassés.

## 0.16.2 — 23 décembre 2026 à 15 h 25

### Modifications
- **Barre de menu** dans un nouvel ordre : Accueil, Tâches, Notes, Objectifs, Projets, Temps, Agents, Clients.

## 0.16.1 — 23 décembre 2026 à 15 h 19

### Ajouts
- **Accueil** : carte « Objectifs en cours » (avancement, temps de la semaine, date visée, alerte sans activité depuis
  14 jours). Avec un accueil personnalisé, l'ajouter par « Personnaliser ».
- **Liste des tâches** : colonne, regroupement et filtre « Objectif ». **Kanban** : filtre par objectif, retenu.
- **Connecteur Claude** : outil `lister_objectifs` ; `objectif_id` dans `lister_taches`, `creer_tache` et
  `modifier_tache` (0 = retirer).

### Technique
- `Task::effectiveObjective()` et `Task::OBJECTIVE_SQL` : l'objectif du projet, sinon celui de la tâche.

## 0.16.0 — 23 décembre 2026 à 15 h 07

### Ajouts
- **Objectifs** : un cap (« Migration serveur », « Développement outil ») qui regroupe des projets et des tâches de
  plusieurs clients. Rubrique « Objectifs », avant Projets : avancement, temps passé / prévu, date visée.
- **Page d'un objectif** : résultat attendu, projets liés, tâches ouvertes par client, terminées repliées ; créer une
  tâche, rattacher ou retirer un projet ou une tâche, déclarer l'objectif atteint.
- **Champ « Objectif »** des fiches projet et tâche. Les tâches d'un projet suivent l'objectif de ce projet.

### Technique
- Table `objectives`, `objective_id` sur `projects` et `tasks` ; `Task::forObjective()`.

## 0.15.1 — 23 décembre 2026 à 13 h 47

### Ajouts
- **Congés pris en compte dans les engagements** : une journée entière de Google Agenda dont le titre contient « Congés
  Gérald » ne donne aucun temps disponible. Ces jours portent la mention « Absent » dans la Semaine.
- **Réglages › Tâches** : champ « Absences » pour ajouter d'autres titres.

### Technique
- `CalendarEvent::isAbsence()`, réglage `absences` de `Capacity`.

## 0.15.0 — 23 décembre 2026 à 13 h 39

### Modifications
- **Temps disponible pour les engagements** : une journée de 8 h moins 2 h réservées (lire et classer les demandes, gérer
  la production, échanger avec les collègues), soit 6 h, moins les rendez-vous. Remplace la part de production (30 %) et
  la marge (30 %), qui donnaient 1 h 40.
- **Réunion de production** (« Point Kanban HC ») comprise dans les 2 h : elle n'est pas déduite en plus.
- **Réglages › Tâches** : heures de travail, temps réservé et titres des rendez-vous compris dans ce temps.
- « Serré » : moins de 2 h de marge, ou moins d'un quart du reste à faire.
- Le temps saisi aujourd'hui en interne, ou sans client, compte d'abord dans le temps réservé.

### Technique
- `Capacity` : réglages `reserved_hours` et `reserved_meetings` ; `production_share` et `margin` ne sont plus lus.

## 0.14.0 — 23 décembre 2026 à 10 h 34

### Ajouts
- **Liens et documents d'un projet**, sans passer par une note : section « Liens et documents » de la page du projet.
  - « Ajouter un lien » : adresse web et nom facultatif (sinon, le nom du site).
  - « Ajouter des documents » : plusieurs fichiers à la fois (PDF, images, Word, Excel, ZIP, e-mails…), aperçu des images,
    ouverture dans un nouvel onglet. Un lien ou un document se renomme et se supprime depuis la liste.
  - Supprimer un projet, ou son client, efface ses liens et ses documents (indiqué dans la confirmation).

### Technique
- Table `project_documents`, fichiers sur le disque privé (`projets/`), route `projects.file` ; `PrivateFile` sert les
  fichiers des notes et des projets.

## 0.13.1 — 23 décembre 2026 à 10 h 28

### Ajouts
- **Le projet dans les vues de tâches** : son nom, en italique gris, sur les cartes ; colonne, regroupement et filtre
  « Projet » dans la Liste ; filtre par projet dans le Kanban, retenu comme celui du client.
- **Fiche client** : bloc « Projets » (statut, avancement, temps passé, fin prévue) et bouton « Nouveau projet », le
  client déjà choisi.
- **Connecteur Claude** : outil `lister_projets` ; projet d'une tâche affiché, et modifiable par `creer_tache` et
  `modifier_tache` (`projet_id`, 0 = retirer) ; `lister_taches` filtre par projet.

### Technique
- `Project::withProgress()` et `progressLabel()`, communs à la rubrique, à la fiche client et au connecteur.

## 0.13.0 — 23 décembre 2026 à 10 h 14

### Ajouts
- **Rubrique « Projets »**, entre Clients et Notes : un projet appartient à un client et regroupe ses tâches et ses
  notes. Il est créé à la main ; statut, début, fin prévue, description et bon de commande (facultatif).
  - Liste avec onglets Ouverts, Terminés et Tous, recherche, filtres client et statut, avancement, temps passé et prévu.
  - Page d'un projet : avancement, temps, prochains engagements, tâches ouvertes, tâches terminées repliées, notes. On y
    crée une tâche ou une note déjà rattachée, on y rattache l'existant, on l'en retire sans le supprimer.
  - Terminer un projet qui a des tâches ouvertes est possible : un avertissement les compte, elles ne changent pas.
- **Champ « Projet »** sur les fiches tâche et note, parmi les projets ouverts du client. Une tâche dupliquée garde son
  projet ; une tâche ou une note qui change de client en sort.

### Technique
- Table `projects`, colonnes `project_id` de `tasks` et `client_notes` (projet supprimé = tâches et notes détachées).
  `ProjectResource`, `ViewProject`, trait `DeletesNotes` partagé avec la fiche client. Tests `ProjectsTest`.

## 0.12.8 — 22 décembre 2026 à 18 h 18

### Modifications
- **Semaine plus lisible.**
  - Les tâches terminées d'un jour sont repliées en une ligne en bas de la colonne (« ✓ 4 terminées · 1 h 20 ») ; un
    clic les déplie. Le nombre en tête du jour compte les tâches à faire.
  - Les engagements du jour tiennent dans une pastille « 2 promis » (rouge si l'un est intenable ou dépassé) ; un clic
    donne la liste, avec le client.
  - En-tête des jours : « Saisi » seulement pour aujourd'hui et les jours passés ; « Férié » écrit à côté du jour ;
    barre de production client face à la capacité du jour (aujourd'hui : capacité restante), avec « +50 min de trop »
    en rouge en cas de dépassement.
  - L'aide de la colonne « À planifier » passe dans une icône « ? ».
- **Cartes (Semaine, Kanban, Terminées).**
  - Les boutons n'apparaissent qu'au survol de la souris (toujours visibles au toucher, et sur une carte dont le chrono
    est ouvert).
  - Le préfixe « Client > » du nom est masqué quand il répète le client de la tâche (« HC > mises à jour » du client
    HC) ; le nom complet reste en infobulle et en base.
  - « ⏱ 20 min » au lieu de « 0 min / 20 min » tant que rien n'est saisi.
- **Couleurs simplifiées** : la couleur est réservée à ce qui demande une action. Tâches terminées en gris discret (au
  lieu du vert), nom du client en gris foncé (au lieu de framboise), drapeau d'un engagement tenable en gris ; orange
  pour un engagement serré et rouge pour une alerte, comme avant.

### Corrections
- La couleur rouge du « Prévu » comparait toutes les tâches du jour (HC comprises) à la capacité de production client :
  la barre compare désormais la seule production client à cette capacité.

### Technique
- `Task::cardName()`, données `clientPlanned`, `holiday`, `future` des jours (`TaskWeek`), replis `<details>` en
  `wire:ignore.self` (restent ouverts après une action). Tests dans `TasksTest`.

## 0.12.7 — 22 décembre 2026 à 16 h 55

### Modifications
- **Semaine** : dans « Promis : », le nom du client est en gris clair, pour le distinguer du nom de la tâche.

## 0.12.6 — 22 décembre 2026 à 16 h 50

### Modifications
- **Semaine** : la ligne « Promis : » en tête de chaque jour donne le client de chaque engagement entre parenthèses
  (par exemple « Point sur les demandes (Camping Al Sol) »).

### Corrections
- Le numéro de version affiché dans la barre de gauche (fichier `VERSION`) était resté à 0.12.1 depuis la 0.12.2.

## 0.12.5 — 22 décembre 2026 à 14 h 31

### Modifications
- **« Voir les engagements » ouvre une fenêtre** au lieu de quitter la page (Kanban, Semaine, Terminées, Liste) : le
  tableau des engagements, du plus grave au moins grave. Sur le Kanban, la Semaine et les Terminées, un clic sur le
  nom d'une tâche ouvre sa fiche. Un lien en bas mène à la page Engagements complète (charge des 6 semaines, bilan).

### Technique
- Tableau commun `tasks/commitments-table.blade.php` (page Engagements et fenêtre `gap-commitments` du bandeau).
  Test dans `CommitmentsTest`.

## 0.12.4 — 22 décembre 2026 à 10 h 56

### Modifications
- Les cartes « En cours » ont aussi un liseré bleu à gauche. Une tâche en retard garde son liseré rouge, et un chrono
  ouvert son liseré vert (orange en pause).

## 0.12.3 — 22 décembre 2026 à 10 h 54

### Modifications
- Fond bleu des cartes « En cours » plus marqué (22 % au lieu de 12 %).

## 0.12.2 — 22 décembre 2026 à 10 h 49

### Modifications
- **Tâches « En cours » repérables d'un coup d'œil** : leur carte prend un fond bleu léger (la couleur de leur badge
  d'état), dans le Kanban, la Semaine et partout où les cartes de tâches s'affichent.

### Technique
- Classe `gt-card-active` sur la carte (`tasks/card.blade.php`), style dans `tasks/styles.blade.php`. Test dans `TasksTest`.

## 0.12.1 — 22 décembre 2026 à 0 h 18

### Ajouts
- **Avant de promettre : la date tenable.** Dans la fiche d'une tâche, dès que le temps prévu est rempli, GAP donne la
  première date que vous pouvez promettre sans rendre intenable un autre engagement ni aggraver un engagement déjà en
  alerte. Si la date choisie pose problème, la ligne passe en rouge et dit pourquoi (capacité manquante, engagements
  qu'elle ferait basculer ou aggraverait).
- **Notifications sur le téléphone** : un point des engagements chaque matin (dates promises à J-7, J-3, J-1 et le
  jour même, engagements à commencer aujourd'hui au plus tard), et une alerte dès qu'un engagement devient intenable
  ou dépasse sa date (de 7 h à 21 h). Les deux se coupent dans Réglages › Mobile et notifications.
- **Bilan des engagements** en bas de Tâches › Engagements : sur 180 jours, engagements tenus, tenus sans report, en
  retard (avec le retard moyen), reports de date, et temps réel face au temps prévu.
- **Correction des estimations** : dès 5 tâches terminées avec un temps prévu, si vous dépassez vos estimations (par
  exemple de 40 %), le reste à faire des engagements en tient compte. Jamais moins que le temps prévu. Interrupteur
  dans Réglages › Tâches.
- **Claude** : nouvel outil « charge_engagements » pour faire le point depuis claude.ai, et demander quelle date
  promettre pour un temps prévu donné.

### Technique
- `CommitmentPlanner::advise()`, `App\Services\Commitments\Track`, `TaskForm::advice()`, types de notification
  `commitments` et `commitment_alert`, outil `ChargeEngagementsTool`. Tests dans `CommitmentsTest`.

## 0.12.0 — 22 décembre 2026 à 0 h 05

### Ajouts
- **Engagements clients.** Une tâche peut porter une date « Promis au client le », distincte de son échéance (le jour
  où vous la faites). Glisser une carte dans la Semaine ne déplace plus jamais une promesse. Un engagement est ferme : il
  demande un temps prévu, et changer sa date demande un motif, gardé dans l'historique.
- **Calcul de charge commun.** GAP compare le travail restant de tous les engagements (temps prévu − temps saisi) à
  votre capacité réelle : 8 h par jour, 30 % de production client, 30 % de marge pour l'imprévu, soit environ 1 h 40 par
  jour ouvré, moins les rendez-vous de Google Agenda et les jours fériés. Chaque engagement est Tenable, Serré, Intenable ou Dépassé, avec
  la date à laquelle le commencer au plus tard, et GAP dit combien d'heures sont de trop.
- **Nouvel onglet Tâches › Engagements** (le premier) : situation d'ensemble, charge des 6 semaines à venir face à la
  capacité, engagements du plus grave au moins grave, et tâches « à qualifier ».
- **Accueil** : carte « Engagements » toujours en tête, hors personnalisation. **Vues Tâches** : bandeau d'alerte (rouge
  si un engagement est intenable ou dépassé). **Cartes** : drapeau avec compte à rebours (J-3, Dépassé de 2 j) et
  liseré rouge en cas d'alerte. **Semaine** : capacité du jour et engagements promis ce jour-là.
- Réglages › Tâches : heures par jour, part de production client et marge.

### Modifications
- Les tâches ouvertes qui avaient déjà une échéance sont « à qualifier » : à revoir une par une (« Prendre
  l'engagement » ou « Pas un engagement ») ; leur échéance reste leur jour prévu.

### Technique
- `tasks.promised_on`, `tasks.to_qualify`, table `commitment_changes` ; `App\Services\Commitments\{Capacity,
  CommitmentPlanner}`, `App\Enums\CommitmentLevel`, `App\Support\FrenchHolidays`, page `TaskCommitments`. `CommitmentsTest`.

## 0.11.0 — 21 décembre 2026 à 22 h 32

### Ajouts
- **Bon de commande d'une tâche.** La fiche d'une tâche propose les bons de commande actifs de son client, lus dans
  Frontiva par Hybride Manager (projets « En commande », « En production » et « À facturer »). La carte affiche
  « BC » et son numéro ; Claude le voit dans la fiche de la tâche.
- Un bon qui n'est plus actif reste affiché sur les tâches qui y sont liées, marqué « plus actif ». Changer le client
  d'une tâche retire le bon de commande de l'ancien client.

### Modifications
- La relecture nocturne de Hybride Manager passe de 3 h 40 à 4 h 10, après sa lecture de Frontiva : les bons de
  commande sont ceux de la nuit.

### Technique
- Table `hm_orders` (`HmOrder`), colonne `tasks.hm_order_id` (`Task::hmOrder`), remplies par `HmSyncer` depuis
  `bons_de_commande` de l'API de HM (1.181.0). `OrdersTest`.

## 0.10.8 — 21 décembre 2026 à 16 h 13

### Modifications
- Semaine : les cartes rangées sous un jour n'affichent plus leur date, déjà donnée par la colonne ; l'heure reste
  (« 14 h 30 »). Les colonnes « À planifier », « En retard » et « Sans date » gardent la date.
- Semaine : un rendez-vous de Google Agenda tient sur une ligne, l'heure puis le nom, coupé par « … » s'il est trop
  long ; le nom complet et le lieu s'affichent au survol.
- Cartes de tâches terminées : 3 lignes, le nom (coupé par « … »), le client et le temps passé (sans le temps prévu),
  puis les boutons.

## 0.10.7 — 21 décembre 2026 à 15 h 38

### Modifications
- Cartes de tâches plus compactes (Kanban, Semaine, Terminées, fiche client) : le nom prend toute la largeur de la
  carte, les infos (client, échéance, temps, chrono) et une rangée de petits boutons se partagent la ligne du dessous,
  interlignes et marges resserrés. Une carte prend environ 40 % de hauteur en moins dans la Semaine, jusqu'à 38 % dans le
  Kanban. Un clic n'importe où sur la carte, hors des boutons, ouvre toujours sa fiche.

## 0.10.6 — 21 décembre 2026 à 14 h 51

### Ajouts
- Accueil : carte « Notes favorites » (dans la disposition par défaut, à côté de « Inbox à trier ») avec les notes
  mises en favori, de la plus récemment ajoutée à la plus ancienne ; un clic ouvre la page de la note, « Favoris → »
  l'onglet Favoris de la rubrique Notes.

### Modifications
- Cartes de tâches terminées (Semaine, Kanban, Terminées, fiche client) : fond vert léger, en plus du nom barré.

## 0.10.5 — 21 décembre 2026 à 13 h 56

### Ajouts
- Notes : une note se met en favori par l'étoile, au début de sa ligne dans la liste ou en haut de sa page (clic à
  nouveau = retirée). Onglet « Favoris » de la rubrique Notes, avec leur nombre : les notes en favori, de la plus
  récemment ajoutée à la plus ancienne. Mettre en favori ne change pas la date « modifiée le » de la note.

### Technique
- Colonne `client_notes.favorited_at` (migration `notes_favorites`), `ClientNote::toggleFavorite()` (écriture directe,
  sans événement du modèle ni `updated_at`), portée `favorites()`.

## 0.10.4 — 21 décembre 2026 à 10 h 54

### Ajouts
- Fiche d'une tâche (clic sur sa carte, ou Modifier dans la Liste) : section « Saisies de temps » avec toutes les
  saisies de la tâche (date et heure, chrono ou à la main, durée, facturable, note) et leur total. Chaque saisie se
  modifie (début, durée, facturable, note, ou rattachement à une autre tâche) ou se supprime (après confirmation) ;
  « Ajouter du temps » en saisit une nouvelle. Le temps réalisé des cartes suit à la fermeture de la fiche.

## 0.10.3 — 21 décembre 2026 à 10 h 28

### Ajouts
- Semaine : l'ordre des cartes dans un jour et dans « À planifier » se choisit par glisser-déposer, comme dans le
  Kanban (trait d'insertion). Une carte déposée depuis un autre jour ou depuis « À planifier » se place à l'endroit
  visé ; avec Ctrl, la copie aussi, l'original gardant sa place. Les cartes jamais rangées suivent, par heure.
  Une tâche dont l'échéance change depuis sa fiche va en fin de journée.

### Technique
- Colonne `tasks.week_order` (migration `ordre_semaine`). Glisser-déposer commun au Kanban et à la Semaine : vue
  `filament.gap.tasks.sortable` (`gapSortable()`), rangs posés par `Task::applyOrder()`.

## 0.10.2 — 21 décembre 2026 à 09 h 52

### Ajouts
- Cartes de tâches : un chrono ouvert se voit sur la carte (bord vert, pastille « Chrono » avec la durée qui avance ;
  orange « En pause »). Le bouton ▶ laisse alors la place à Pause / Reprendre et à Arrêter (même arrêt que la barre du
  haut : l'heure de fin est demandée si le chrono a été oublié).
- Kanban : l'ordre des cartes dans une colonne se choisit par glisser-déposer (un trait montre où la carte va se
  placer). L'ordre est retenu séparément pour « Par suivi » et « Par état » ; les cartes jamais rangées suivent, par
  échéance. Une carte changée de colonne depuis sa fiche va en fin de colonne.

### Technique
- Colonnes `tasks.board_order_track` et `tasks.board_order_state` (migration `ordre_kanban`).

## 0.10.1 — 21 décembre 2026 à 09 h 12

### Ajouts
- Tâches : bouton « Dupliquer » sur chaque carte (Semaine, Kanban, Terminées, fiche client). La copie garde le nom,
  le client, l'échéance, le temps prévu, les listes de valeurs, les notes liées et la demande de créneau ; elle repart
  « Pas commencé » (une tâche urgente reste urgente), sans temps passé.
- Semaine : glisser une carte avec Ctrl (ou Alt) enfoncé dépose une copie sur le jour visé ; l'original ne bouge pas.

## 0.10.0 — 20 décembre 2026 à 20 h 02

### Ajouts
- Réglages › Historique des accès : chaque connexion à GAP (adresse IP, pays, navigateur), les connexions refusées
  (adresse Google non autorisée), les accès bloqués hors de France (regroupés par adresse et par heure, avec le nombre
  de tentatives), la création et l'usage du lien de secours, et les déconnexions. Onglets Tout, Connexions, Refus et
  Lien de secours ; filtres par événement, pays et 7 derniers jours. Gardé 12 mois.
- Écran Sécurité : bloc « Activité des 7 derniers jours » (connexions, refus, tentatives hors de France, lien de
  secours) avec les derniers accès et un lien vers l'historique complet.

## 0.9.2 — 20 décembre 2026 à 19 h 51

### Corrections
- Notes : la poignée « ⋮⋮ » s'affiche aussi quand la souris arrive par la marge de gauche, là où se trouve la poignée,
  et plus seulement en survolant le texte du bloc.

## 0.9.1 — 20 décembre 2026 à 19 h 48

### Modifications
- Page d'une note : le texte est sur un fond blanc, dans un cadre avec sa barre d'outils.
- Documents : présentés en liste, avec un aperçu des images, et pour chacun un bouton « Ouvrir » (nouvel onglet ; PDF
  et images s'affichent dans le navigateur) et « Retirer ». Une zone « Ajouter des documents » suit la liste ; les
  fichiers ajoutés rejoignent la liste à l'enregistrement.
- Tâches liées : le client se choisit d'abord (le champ des tâches attend jusque-là), puis seules ses tâches actives
  sont proposées (une tâche terminée déjà liée reste affichée). Le champ est placé juste après le client.

### Corrections
- La poignée « ⋮⋮ » des blocs était trop basse par rapport au début du bloc : elle est maintenant alignée sur sa
  première ligne (paragraphes, titres, listes).

## 0.9.0 — 20 décembre 2026 à 19 h 18

### Ajouts
- Notes : chaque note s'écrit sur sa propre page, comme une page Notion, au lieu d'une fenêtre. Le titre est en grand,
  la bande « Propriétés » (client, date, tâches liées) se replie en haut, l'éditeur prend toute la largeur et les
  documents ont leur zone de dépôt sous le texte.
- Enregistrement automatique : la note s'enregistre seule 1,5 s après la dernière frappe (« Enregistré à 16 h 05 » en
  haut de la page) ; le bouton Enregistrer reste en secours. Une nouvelle note se crée avec « Créer la note », puis
  tout s'enregistre seul.
- Contenu à la manière de Notion : menu « / » pour insérer un bloc (titres 1 à 3, listes, cases à cocher, citation,
  code, tableau, dépliant, deux ou trois colonnes, séparateur) ; cases à cocher, barrées une fois cochées ; poignée
  « ⋮⋮ » à gauche du bloc survolé pour le déplacer entre deux autres ; barre de mise en forme au-dessus du texte
  sélectionné (gras, italique, souligné, barré, code, surligné, lien).
- Images collées ou déposées directement dans le texte (gardées en privé, effacées avec la note ou quand elles sont
  retirées du texte). Surlignage et couleurs du texte dans la barre d'outils.

### Modifications
- Fiche client : « Nouvelle note » ouvre la page de la note, le client déjà choisi ; le titre d'une note et son crayon
  ouvrent sa page. Rubrique Notes : « Ouvrir » mène à la page ; la fenêtre « Lire » garde un bouton « Ouvrir la note ».
- Lecture : les nouveaux blocs (cases, tableaux, dépliants, colonnes, code, images) s'affichent dans la fenêtre
  « Lire » et sur la fiche client.

### Technique
- Pages `CreateClientNote` (`/notes/nouvelle?client=`) et `EditClientNote` (`/notes/{n°}`, `autosave()`, vue
  `filament.notes.autosave`). Extension de l'éditeur `resources/js/notes-editor/index.js`, compilée par
  `npm run build` dans `public/js/gap/notes-editor.js` (versionné), chargée par `App\Support\NoteEditor\NoteEditorPlugin`
  (cases à cocher aussi côté serveur, `data-checked` gardé par le nettoyage du HTML).

## 0.8.12 — 20 décembre 2026 à 15 h 50

### Ajouts
- Notifications : une idée déposée par Claude ou un agent arrive sur le téléphone (« Idée de … », titre de l'idée ;
  un appui ouvre la demande). Les idées saisies dans GAP ne sont pas notifiées. Type « Idée de Claude » réglable
  dans Réglages › Mobile et notifications.
- Accueil : carte « Idées à trier » (affichée par défaut) avec le nombre d'idées au statut Demande, les cinq plus
  récentes et le nombre de demandes acceptées ou en cours.

### Technique
- Job `NotifyFeatureRequest` (événement `created` de `FeatureRequest`, source claude), `Reminders::request()`, carte
  `requests` de `DashboardCards`. Tests dans `NotificationsTest` et `FeatureRequestsTest`.

## 0.8.11 — 20 décembre 2026 à 15 h 44

### Ajouts
- Demandes de fonctionnalités : nouvel écran Réglages › Demandes pour noter les idées d'évolution de GAP. Chaque
  demande a une rubrique, une priorité (haute, normale, basse), une version prévue et un statut : Demande, Acceptée,
  En cours, Livrée ou Refusée (avec son motif). Onglets Ouvertes, À trier, Acceptées, En cours, Livrées, Refusées et
  Toutes ; la fiche montre la date de chaque étape.
- Bouton « Idée » (ampoule) dans la barre du haut : une idée se dépose depuis n'importe quel écran, rangée par défaut
  dans la rubrique de cet écran.
- Connecteur Claude : outils « lister_demandes » et « creer_demande », pour que Claude consulte les idées et en dépose
  de nouvelles (notées au journal des agents).
- Une version du journal qui cite une demande par son numéro la marque livrée toute seule ; sur la page Nouveautés,
  chaque version a son ancre et le numéro cité mène à la demande.

### Technique
- Table `feature_requests` (migration `demandes`), modèle `FeatureRequest`, statuts `RequestStatus`, commande
  `demandes:livrer` (toutes les 10 minutes et au déploiement). Tests `FeatureRequestsTest` et `ClaudeConnectorTest`.

## 0.8.10 — 20 décembre 2026 à 15 h 32

### Modifications
- Nouveautés : les deux histogrammes (mises à jour et modifications) sont réunis en un seul, « Changements par jour ».
  Chaque barre empile les modifications du jour par rubrique (ajouts, modifications, corrections, technique) ;
  le nombre de mises à jour du jour, leur type et leurs versions s'affichent au survol, et le total de la période
  dans l'en-tête.

### Technique
- `ChangelogStats::summary()` rend un seul graphique (`chart`) au lieu de `updates` et `changes`. Tests dans
  `ChangelogStatsTest` et `ScreensTest`.

## 0.8.9 — 20 décembre 2026 à 0 h 37

### Ajouts
- Tâches : champ « Notes liées » sur la fiche d'une tâche, pour la lier à une ou plusieurs notes d'intervention de son
  client. Une note peut aussi concerner plusieurs tâches (champ « Tâches liées » de la note).

### Modifications
- Fiche d'une tâche : échéance, heure, Quand, temps prévu, créneau Google Agenda, temps réalisé, lead time et date de
  création sont regroupés dans un encart « Dates et temps » encadré et coloré.

### Technique
- Migration `notes_taches` : table `client_note_task`, lien unique `client_notes.task_id` repris puis retiré.
  Test dans `TasksTest`.

## 0.8.8 — 20 décembre 2026 à 0 h 13

### Modifications
- Rubrique Tâches : un clic sur « Tâches » rouvre la dernière page quittée avec ses réglages (semaine affichée, client
  du kanban, période des terminées), et plus seulement la dernière vue.
- Tâches › Liste : la recherche et le tri sont gardés pendant la session, comme les filtres.

### Technique
- `Tasks::remember(vue, réglages)` (préférences « tasks.view » et « tasks.query », réglages permis par
  `Tasks::QUERY`), appelé par `dehydrate()` de chaque vue. Test dans `TasksTest`.

## 0.8.7 — 20 décembre 2026 à 0 h 00

### Ajouts
- Temps prévu d'une tâche (fiche de la tâche, « 1h30 », « 45 min »…). Il remplace « H prévue », qui n'était rempli
  sur aucune tâche.
- Cartes de tâches : temps réalisé / temps prévu (« ⏱ 45 min / 1 h 30 »), en rouge quand le prévu est dépassé.
- Tâches › Semaine : en tête de chaque jour, le temps prévu de ses tâches et le temps saisi ce jour-là (toutes saisies).

### Technique
- Migration `temps_prevu` : colonne `tasks.planned_minutes`, `planned_time` retirée. Test dans `TasksTest`.

## 0.8.6 — 19 décembre 2026 à 23 h 39

### Ajouts
- Bouton Supprimer (corbeille) sur chaque carte de tâche (Semaine, Kanban, Terminées, fiche client), après
  confirmation. Le temps passé sur la tâche reste compté pour son client.

### Modifications
- Tâches › Semaine : les jours se partagent toute la largeur de la page.
- Cartes de tâches plus compactes : leurs boutons sont rangés sur deux colonnes.

### Technique
- Action `deleteTask` du trait `EditsTasks` ; grille des jours `.gt-days-week` (`--gt-day-count`). Test dans `TasksTest`.

## 0.8.5 — 19 décembre 2026 à 23 h 13

### Modifications
- Tâches › Semaine : une tâche reposée dans « À planifier » perd de nouveau sa date (retour sur la 0.8.4).

### Corrections
- Tâches › Semaine et Kanban : la carte glissée emporte son numéro, pour que le dépôt sur un jour ou une colonne
  fonctionne dans tous les navigateurs.

## 0.8.4 — 19 décembre 2026 à 22 h 59

### Modifications
- Tâches › Semaine : une tâche reposée dans « À planifier » garde sa date (avant : la date était effacée).

## 0.8.3 — 19 décembre 2026 à 22 h 55

### Ajouts
- Tâches › Semaine : colonne « À planifier » à gauche des jours. Glisser une tâche sur un jour lui donne cette
  échéance et la passe En production ; la reposer dans « À planifier » la remet à planifier, sans date. Les tâches
  des jours, en retard et sans date se glissent aussi d'un jour à l'autre.
- Réglages › Tâches : ajouter le samedi et le dimanche à la vue Semaine.

### Modifications
- La vue Semaine montre du lundi au vendredi. Un samedi ou un dimanche qui a des tâches s'affiche tout de même.
- Le numéro et les dates de la semaine affichée (« Semaine 52 · 21 – 25 décembre 2026 ») sont dans la barre d'outils,
  quelle que soit la semaine ; les boutons Précédente et Suivante donnent les dates de leur semaine au survol.

### Technique
- `App\Support\WeekDays` (réglage `tasks.week_weekend`), page `TaskSettings` (`/reglages/taches`), `TaskWeek::moveTo()`
  et `rangeLabel()`. Tests dans `TasksTest`.

## 0.8.2 — 18 décembre 2026 à 20 h 19

### Modifications
- Nouvelle icône de GAP : un G blanc sur fond framboise, dans l'onglet du navigateur, sur l'écran d'accueil du
  téléphone (application installée), dans les notifications et pour l'extension Chrome « GAP — Chronos » (0.8.2).

### Technique
- `favicon.svg` (G tracé, sans police), `favicon.ico` (16/32/48), `apple-touch-icon.png`, `public/icons/gap-*.png` et
  `extension/icons/gap-*.png` rendus par ImageMagick sur le serveur.

## 0.8.1 — 18 décembre 2026 à 18 h 02

### Ajouts
- Réglages › Connexions : bouton « Télécharger l'extension » (fichier .zip de l'extension Chrome, à extraire puis à
  charger dans chrome://extensions), avec le mode d'emploi dans le bloc « Extension Chrome ».

### Technique
- `ExtensionDownloadController` (route `extension.download`, `/reglages/extension-chrome.zip`) : archive du dossier
  `extension/` faite à la demande, effacée après l'envoi, compte qui ouvre GAP seulement. Test dans `ExtensionTest`.

## 0.8.0 — 18 décembre 2026 à 17 h 45

### Ajouts
- Plusieurs chronos en même temps : chacun tourne de son côté et son temps compte pour sa tâche (ou son client).
- Pause : un chrono se met en pause et reprend ; le temps de pause n'est pas compté, la saisie reste une seule ligne.
- Extension Chrome « GAP — Chronos » : voir les chronos ouverts, les mettre en pause, les reprendre, les arrêter (avec
  une note), et en démarrer un nouveau en cherchant une tâche ou en choisissant un client (avec une de ses tâches, ou
  sans tâche). Le nombre de chronos en marche s'affiche sur l'icône. Connexion avec le compte Google pro.
- Réglages › Connexions : bloc « Extension Chrome » et action « Couper l'extension ».

### Modifications
- Barre du haut : le chrono en marche le plus récent, avec Pause/Reprendre et Arrêter ; « +N » ouvre la liste de tous
  les chronos ouverts. Elle se met à jour toute seule (chronos lancés depuis l'extension).
- Démarrer le chrono d'une tâche n'arrête plus les autres ; relancer une tâche qui a déjà son chrono le reprend.
- Chrono oublié : en marche depuis plus de 4 h de travail, ou ouvert depuis la veille, même en pause (un chrono en
  pause s'arrête au début de sa pause, sans demander l'heure). Un rappel et une alerte d'accueil par chrono.

### Technique
- Migration `chronos_multiples` : `time_entries.paused_at` et `paused_seconds` ; client OAuth fixe de l'extension.
- `TimeTracker` : `open()`, `openFor()`, `pause()`, `resume()`, `stop(…, note)` ; `start()` renvoie la saisie.
- API `/api/extension` (`routes/api.php`, `ExtensionController`, middleware `EnsureExtensionAccess`, portée `chrono`).
- Dossier `extension/` (Manifest V3, identifiant fixe). Tests `ExtensionTest`, `TimeTest` complété.
- `public/.user.ini` retiré : o2switch l'ignore, les limites d'envoi sont réglées pour tout le compte.

## 0.7.10 — 16 décembre 2026 à 11 h 58

### Ajouts
- Connecteur Claude : l'adresse gerald.gyss@gmail.com peut relier un compte Claude à GAP, en lecture et en écriture.
  Elle n'ouvre pas l'application, réservée à gerald@hybride-conseil.fr.
- Page d'autorisation de Claude : lien « Utiliser une autre adresse ».

### Modifications
- « Couper Claude » : choix des connexions à couper, une par une ; l'écran Connexions indique l'adresse de chacune.

### Technique
- Réglage `GAP_CONNECTOR_EMAILS`, `User::canUseConnector()` et middleware `LimitConnectorAccounts` (session fermée après
  l'autorisation, ou dès une autre page). Tests `GoogleLoginTest` et `ClaudeConnectorTest` complétés.

## 0.7.9 — 14 décembre 2026 à 11 h 47

### Ajouts
- Rubrique « Notes » dans la barre, entre Clients et Temps : toutes les notes d'intervention, tous clients confondus,
  de la plus récente à la plus ancienne (date, client, titre, début du texte, nombre de documents). Un clic ouvre la
  note entière avec ses documents ; le nom du client mène à l'historique de sa fiche.
- Recherche dans le titre, le contenu et le nom du client ; filtres client, période (du… au…) et documents ;
  regroupement par mois ou par client.
- « Nouvelle note » depuis la rubrique, avec le choix du client (la liste des tâches liées suit le client choisi).

### Technique
- `ClientNoteResource` (`/notes`) ; `ClientNoteForm` sert la fiche client (client fixé) et la rubrique (client à
  choisir) ; styles des notes déplacés dans `theme.css`. Tests `ClientNotesTest` complétés.

## 0.7.8 — 14 décembre 2026 à 11 h 37

### Ajouts
- Notes d'intervention sur la fiche client : bouton « Nouvelle note » (date de l'intervention, titre, contenu mis en
  forme : gras, italique, souligné, barré, lien, intertitre, listes, citation ; tâche liée facultative). Le contenu est
  facultatif quand un document est joint.
- Documents joints aux notes (PDF, Word, Excel, PowerPoint, OpenDocument, images, CSV, ZIP, e-mails ; 20 Mo au plus
  par fichier, limite réelle du serveur affichée sous le champ). Ils restent privés : ouverts seulement par le compte
  connecté, sous leur nom d'origine.
- « Historique des interventions » en bas de la fiche client : les notes de la plus récente à la plus ancienne (les 10
  dernières visibles, les autres repliées), avec leurs documents ; modifier ou supprimer une note.

### Technique
- Table `client_notes` (`App\Models\ClientNote`) ; documents sur le disque privé (`storage/app/private/notes/{client}`),
  route `notes.file` ; un document retiré ou une note supprimée efface le fichier. Contenu affiché nettoyé
  (`RichContentRenderer`). `config/livewire.php` et `public/.user.ini` : envois jusqu'à 20 Mo. Tests `ClientNotesTest`.

## 0.7.7 — 14 décembre 2026 à 10 h 45

### Ajouts
- Nouveautés : deux histogrammes par jour, du premier jour du journal à aujourd'hui (60 jours au plus). « Mises à jour
  par jour » répartit chaque jour entre évolutions (0.y.0) et retouches (0.y.z) ; « Modifications par jour » compte les
  lignes du journal par rubrique (Ajouts, Modifications, Corrections, Technique). Au survol : le détail du jour et ses
  versions.

### Technique
- `App\Support\ChangelogStats` lit les titres et les rubriques de CHANGELOG.md (adapté de Hybride Manager) ; vue
  `filament.pages.changelog-chart` ; barres empilées `.lb-day-stack` / `.lb-stk-*`. Tests `ChangelogStatsTest`.

## 0.7.6 — 13 décembre 2026 à 20 h 11

### Ajouts
- Accueil personnalisable, comme dans Hybride Manager : bouton « Personnaliser », puis glisser une carte pour la
  déplacer (ou ‹ ›), ✕ pour la masquer, « + » pour en ajouter une depuis la réserve ; « Disposition par défaut »
  pour revenir au départ. Rien n'est gardé avant « Enregistrer ».
- Trois nouvelles cartes dans la réserve : Urgentes, En attente (état ou suivi), Temps du mois et de l'année.

## 0.7.5 — 13 décembre 2026 à 20 h 05

### Modifications
- Accueil refait : le déroulé des étapes de construction est retiré. À la place : les tâches du jour et en retard, les
  échéances des 7 prochains jours, l'Inbox à trier, le temps de la semaine par client (part facturable en foncé), les
  tâches terminées de la semaine (nombre, lead time moyen, ratio touch time / lead time) et les agents (prochain
  lancement, derniers comptes rendus). L'agenda du jour reste. Chaque chiffre et chaque tâche s'ouvre d'un clic.
- Nouveau chiffre « Dans l'Inbox, à trier » ; sur téléphone, les chiffres sont rangés sur deux colonnes.
- Liste des tâches : nouveau filtre « Suivi ».

## 0.7.4 — 13 décembre 2026 à 19 h 53

### Corrections
- Application installée sur Android : la barre du bas pouvait garder l'ancienne couleur (bleu). Le manifeste a
  désormais une adresse fixe et n'est plus gardé en cache, pour qu'Android mette à jour l'application installée
  (couleurs, icônes).

## 0.7.3 — 13 décembre 2026 à 19 h 43

### Modifications
- Nouvelle couleur de GAP : framboise #a21968 à la place de l'orange (#f2542d et #cf401c). Elle sert à la fois pour la
  marque (favicon, icône de l'application, barre du navigateur, picto actif) et pour les boutons et les liens : texte blanc
  bien lisible (contraste 7,3). Pages d'autorisation de Claude, d'accès temporaire et hors connexion comprises.

### Technique
- Gamme de 11 nuances recalculée sur la teinte de #a21968 (OKLCH) ; boutons et liens revenus à la nuance 600 ;
  icônes PNG recolorées, favicon.ico rendu par ImageMagick ; cache du service worker renouvelé.

## 0.7.2 — 13 décembre 2026 à 19 h 37

### Modifications
- Boutons et liens en orange foncé #cf401c, plus lisible sous un texte blanc (contraste 4,8 au lieu de 3,45). L'orange
  #f2542d reste la couleur de GAP (icônes, barre du navigateur, picto actif, graphiques). Boutons des pages
  d'autorisation de Claude, d'accès temporaire et hors connexion compris.

## 0.7.1 — 13 décembre 2026 à 19 h 34

### Modifications
- Nouvelle couleur de GAP : orange #f2542d à la place du bleu #436bd7 (boutons, liens, onglet et picto actifs, favicon,
  icône de l'application sur le téléphone, barre du navigateur, pages d'autorisation de Claude, d'accès temporaire
  et hors connexion). Le rouge reste réservé aux alertes.

### Technique
- Gamme de 11 nuances recalculée sur la teinte de #f2542d (OKLCH, nuances claires un peu moins saturées pour rester
  dans la gamme sRGB) ; icônes PNG recolorées, favicon.ico rendu par ImageMagick ; cache du service worker renouvelé.

## 0.7.0 — 13 décembre 2026 à 16 h 39

Étape 7 du cahier des charges : GAP sur le téléphone, avec ses notifications.

### Ajouts
- Application installable : GAP s'ajoute à l'écran d'accueil du téléphone (iPhone : Safari › Partager › « Sur l'écran
  d'accueil » ; Android : Chrome › « Installer l'application ») et s'ouvre en plein écran, avec son icône bleue.
  Page « GAP est injoignable » quand le téléphone n'a pas de réseau.
- Notifications sur le téléphone (et l'ordinateur) : échéance proche (30 minutes avant une tâche à heure fixe),
  tâches en retard (chaque matin à 8 h, avec les tâches du jour), chrono oublié (plus de 4 heures ou depuis la veille)
  et compte rendu d'agent (à son dépôt). Un toucher ouvre GAP à la bonne page. Jamais deux fois la même notification.
- Réglages › Mobile et notifications : marche à suivre pour installer GAP, activation des notifications sur l'appareil,
  appareils abonnés (retrait), choix des notifications, essai et dernières notifications envoyées.

### Modifications
- Vue Semaine sur téléphone : jours plus compacts, un jour vide ne prend plus de place.

### Technique
- Web Push (minishlink/web-push 11, clés VAPID tirées sur le serveur, clé privée chiffrée) ; service worker `sw.js`,
  manifeste `manifest.webmanifest` ; commande `notifications:envoyer` toutes les 5 minutes.

## 0.6.1 — 13 décembre 2026 à 16 h 19

### Modifications
- Couleur principale : bleu #436bd7 à la place du bleu #134b91 (boutons, liens, onglet et picto actifs, icônes de
  l'onglet et de l'écran d'accueil). Gamme de 11 nuances refaite sur sa teinte ; texte blanc lisible sur les
  boutons.

## 0.6.0 — 13 décembre 2026 à 16 h 14

Étape 6 du cahier des charges : les agents (tâches planifiées de claude.ai) pilotés depuis GAP.

### Ajouts
- Agents › Registre : chaque tâche planifiée de claude.ai avec son nom, son rôle, son client, l'adresse et le jeton de
  son déclencheur API (jeton chiffré, jamais réaffiché ; champ vide à la modification = jeton gardé), un texte envoyé à
  chaque lancement et sa programmation.
- Lancer : bouton qui demande à claude.ai de lancer la tâche tout de suite, avec un texte facultatif ; lien vers la
  session ouverte sur claude.ai.
- Programmer : jours de la semaine et heure (heure de Paris) ; GAP lance lui-même l'agent à l'heure dite. Un lancement
  manqué de plus de 30 minutes (serveur indisponible) n'est pas rattrapé et apparaît comme « Manqué ».
- Agents › Lancements : journal des lancements (à la main ou programmés), avec le résultat, l'explication d'un refus,
  la session claude.ai et le compte rendu reçu.
- Comptes rendus rattachés : chaque lancement indique à l'agent son numéro ; l'outil « deposer_compte_rendu » du
  connecteur reçoit ce numéro (« lancement_id ») et range le compte rendu sous l'agent et le lancement.

### Technique
- Déclencheur API d'Anthropic (expérimental) : `POST https://api.anthropic.com/v1/claude_code/routines/{trig_…}/fire`,
  limite de 30 lancements par heure et par tâche respectée par GAP ; commande `agents:lancer` chaque minute.

## 0.5.0 — 13 décembre 2026 à 14 h 29

Étape 5 du cahier des charges : le connecteur Claude, en lecture et en écriture.

### Ajouts
- Connecteur Claude : adresse `https://g.hybride.app/mcp` à ajouter dans claude.ai (Paramètres › Connecteurs). Claude
  passe par la connexion Google de GAP puis demande l'autorisation ; seul le compte de Gérald est accepté.
- Lecture : tâches du jour, en retard, de la semaine, ouvertes ou terminées (par client), fiche d'une tâche, clients,
  temps passé (semaine, mois, année, par client, ratio touch time / lead time) et agenda.
- Écriture : créer une tâche (Inbox par défaut, créneau dans l'agenda possible), la modifier ou la terminer, saisir du
  temps, déposer le compte rendu d'un agent.
- Journal : chaque écriture de Claude ou d'un agent est notée avec son nom (Agents › Journal).
- Rubrique Agents : comptes rendus déposés par Claude et les agents, avec la pastille des non lus.
- Réglages › Connexions : bloc « Connecteur Claude » (adresse, connexions actives, dernier appel) et bouton « Couper
  Claude » qui révoque tous ses accès.

## 0.4.0 — 13 décembre 2026 à 13 h 41

Étape 4 du cahier des charges : Google Agenda, en lecture et en écriture.

### Ajouts
- Connexion de Google Agenda dans Réglages › Connexions (compte Google de Gérald, accès hors connexion accordé une
  fois) ; relecture et déconnexion depuis le même écran.
- Rendez-vous de l'agenda dans la vue Semaine, en tête de chaque jour (un clic l'ouvre dans Google Agenda), et
  « Agenda du jour » sur l'accueil.
- Créneau d'une tâche : case « Créneau dans Google Agenda » et durée (60 minutes par défaut) dans la fiche et la saisie
  rapide ; le créneau est posé à l'heure de l'échéance. Les cartes le signalent par une icône calendrier.
- Synchronisation dans les deux sens : un créneau déplacé dans Google déplace la tâche dans GAP (date, heure, durée),
  et une tâche déplacée dans GAP déplace son créneau. Créneau supprimé dans Google : la tâche garde sa date.
- Notifications de Google : GAP relit l'agenda dès qu'il change, avec une relecture de secours toutes les 15 minutes.

### Modifications
- La rubrique « Agenda » grisée de la barre est retirée : l'agenda se lit dans la vue Semaine et sur l'accueil.

## 0.3.1 — 13 décembre 2026 à 0 h 13

### Modifications
- Couleur principale de GAP : bleu #134b91 à la place du corail de Hybride Manager (boutons, liens, barre de pictos,
  chrono, favicon et icône d'écran d'accueil).

### Corrections
- Vue Semaine et filtre « Cette semaine » de la liste : les tâches à échéance du dimanche n'apparaissaient pas.

## 0.3.0 — 12 décembre 2026 à 23 h 47

Étape 3 du cahier des charges : le temps passé, en lean.

### Ajouts
- Chrono : ▶ sur une tâche (liste, kanban, semaine, fiche client) ; le chrono en cours s'affiche en haut de chaque
  écran avec le temps écoulé et un bouton Arrêter. Un seul chrono à la fois : en démarrer un arrête le précédent.
- Chrono oublié (plus de 4 heures, ou commencé un autre jour) : signalé en rouge en haut et sur l'accueil ; l'arrêter
  demande l'heure réelle de fin.
- Saisie de temps à la main (« 1h30 », « 45 », « 2:15 »), sur une tâche ou pour un client sans tâche ; chaque saisie
  est facturable ou non (non facturable par défaut pour HC et Nematis).
- Rubrique Temps : Totaux (semaine, mois ou année ; par jour, semaine ou mois ; par client ; part facturable ;
  tâches terminées, lead time moyen et ratio TT / LD) et Saisies (liste par jour, totaux, modification, filtres).
- Touch time (TT) et lead time (LD) dans la liste des tâches et sur les cartes ; temps du mois et de l'année, avec
  la part facturable, sur la fiche client.
- Accueil : temps passé aujourd'hui et cette semaine, tâches du jour et en retard.

## 0.2.0 — 12 décembre 2026 à 23 h 27

Étape 2 du cahier des charges : clients et tâches.

### Ajouts
- Clients : reliés à un client de Hybride Manager (liste relue chaque nuit, en lecture seule) ou propres à GAP ;
  HC et Nematis sont des clients internes. Fiche client : lien vers Hybride Manager, sites connus de HM, tâches
  ouvertes par suivi.
- Tâches avec les champs de Notion : nom, client, État, Suivi, échéance et heure, heure prévue, Quand, Type, Action,
  Canal, résumé.
- Quatre vues : Liste (groupée par suivi, triée par échéance, filtres client, État, Type et échéance), Kanban
  (colonnes par État ou par Suivi, glisser une carte change sa valeur), Semaine (tâches en production par jour,
  plus les retards) et Terminées (par jour de clôture, avec le lead time). GAP rouvre la dernière vue choisie.
- Saisie rapide d'une tâche depuis n'importe quel écran : touche N ou bouton « Tâche » en haut.
- Réglages › Connexions (Hybride Manager : adresse, clé, relecture) et Réglages › Listes de valeurs (Type, Action,
  Canal, Quand).
- Reprise des tâches de Notion en trois temps (`gap:import-notion`) : correspondances des clients, essai, import.

### Technique
- Commandes `hm:sync` (chaque nuit à 3 h 40) et `gap:import-notion`.

## 0.1.0 — 12 décembre 2026 à 23 h 09

Étape 1 du cahier des charges : le socle.

### Ajouts
- Connexion par Google uniquement, réservée au compte gerald@hybride-conseil.fr : toute autre adresse est refusée.
- Blocage hors France : seules les adresses situées en France ouvrent GAP (base des pays DB-IP Lite, mise à jour
  chaque mois). Restent ouverts le contrôle de santé, le lien de secours et, pour les étapes suivantes, le connecteur
  Claude et les webhooks.
- Lien de secours pour un déplacement à l'étranger : il ouvre GAP pendant 10 minutes à l'adresse qui l'utilise
  (écran Réglages › Sécurité, ou `php artisan gap:filtre lien`).
- Écran Sécurité : état du blocage, pays de la connexion en cours, lien de secours et ses dernières utilisations.
- Accueil avec l'avancement des huit étapes de construction.
- Thème repris du Labo de Hybride Manager : corail Hybride sur fond beige, barre de pictos (rubriques à venir
  grisées), menu latéral sur mobile.
- Page Nouveautés (ce journal).

### Technique
- Laravel 13, Filament 4, PHP 8.3, file d'attente `database` traitée par le planificateur.
- Commandes `geoip:update` (le 5 du mois) et `gap:filtre etat|on|off|lien` (secours en SSH).
