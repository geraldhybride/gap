# Journal des modifications

GAP (« Gérald App ») : poste de pilotage personnel de Gérald pour son activité chez Hybride Conseil.

## 0.1.0 — 12 décembre 2026 (pas encore en ligne)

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
