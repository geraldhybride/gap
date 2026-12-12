# Journal des modifications

GAP (« Gérald App ») : poste de pilotage personnel de Gérald pour son activité chez Hybride Conseil.

## 0.2.0 — 12 décembre 2026 (pas encore en ligne)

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
