<?php

use App\Models\AccessDetail;
use App\Models\AccessEvent;
use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées : une seule tâche cron sur le serveur, « php artisan schedule:run » chaque minute.
 * withoutOverlapping(n) : verrou de n minutes au plus (0.21.0). Sans durée, il tient 24 h quand le processus est tué
 * par l'hébergeur, et la file, les agents ou les notifications s'arrêtent d'autant.
 */

// Bases DB-IP Lite (blocage hors France ; villes et opérateurs depuis la 0.19.0) : publiées en début de mois.
Schedule::command('geoip:update')->monthlyOn(5, '04:10')->withoutOverlapping(60)->runInBackground();

// Clients de Hybride Manager (API en lecture).
// 04:10 (0.11.0, avant 03:40) : après la lecture de Frontiva par HM (03:50), pour avoir les bons de commande de la nuit.
Schedule::command('hm:sync')->dailyAt('04:10')->withoutOverlapping(60);

// Google Agenda : relecture et renouvellement du canal de notifications (en secours des notifications de Google).
Schedule::command('agenda:sync')->everyFifteenMinutes()->withoutOverlapping(30);

// File d'attente « database » traitée par le planificateur (pas de processus permanent chez o2switch).
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(10);

// Agents (0.6.0) : lancements programmés des tâches planifiées de claude.ai.
Schedule::command('agents:lancer')->everyMinute()->withoutOverlapping(10);

// Demandes (0.8.11) : « demande n° X » dans CHANGELOG.md = demande livrée.
Schedule::command('demandes:livrer')->everyTenMinutes()->withoutOverlapping(10);

// Notifications (0.7.0) : rappels sur les appareils abonnés.
Schedule::command('notifications:envoyer')->everyFiveMinutes()->withoutOverlapping(10);

// Statistiques (0.17.0) : relevé du stock de tâches, en fin de journée.
Schedule::command('stats:releve')->dailyAt('23:50');

// Nom de machine des adresses de l'historique des accès (0.19.0) : lent, donc à part.
Schedule::command('acces:noms')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();

// Historique des accès (0.10.0) et détail des tentatives (0.19.0) : gardés 12 mois.
Schedule::command('model:prune', ['--model' => [AccessDetail::class, AccessEvent::class]])->dailyAt('04:40');

// Sauvegarde de la base (0.21.0) : chaque nuit, hors du dossier de l'application, gardée 30 jours.
Schedule::command('sauvegarde:base')->dailyAt('03:20')->withoutOverlapping(60);

// Connexions Claude et extension (0.21.1) : jetons expirés et clients jamais autorisés.
Schedule::command('connexions:purger')->dailyAt('04:50')->withoutOverlapping(60);
