<?php

/*
 * Réglages propres à GAP (Gérald App).
 */

return [

    /*
     * Connexion : par Google uniquement, réservée à cette adresse (une seule personne). Toute autre adresse est
     * refusée, même d'un domaine Google Workspace connu.
     */
    'allowed_email' => env('GAP_ALLOWED_EMAIL', 'gerald@hybride-conseil.fr'),

    /*
     * Connecteur Claude : adresses Google de plus (séparées par des virgules) qui peuvent relier un compte Claude à
     * GAP, en lecture et en écriture, sans jamais ouvrir l'application. L'adresse ci-dessus le peut toujours.
     */
    'connector_emails' => env('GAP_CONNECTOR_EMAILS', ''),

    /*
     * Blocage hors France (App\Http\Middleware\RestrictToFrance) : seules les adresses situées dans ces pays passent,
     * d'après la base DB-IP Lite (storage/app/geoip, commande geoip:update). Coupé par GAP_COUNTRY_FILTER=false, ou
     * en secours par « php artisan gap:filtre off ».
     */
    'country_filter' => [
        'enabled' => (bool) env('GAP_COUNTRY_FILTER', true),
        'countries' => ['FR'],
    ],

    /*
     * Temps passé : un chrono qui tourne depuis plus de ce nombre d'heures, ou qui a commencé un autre jour, est signalé
     * comme oublié (barre du haut, accueil).
     */
    'timer' => [
        'forgotten_hours' => (int) env('GAP_TIMER_FORGOTTEN_HOURS', 4),
    ],

    /*
     * Extension Chrome des chronos (0.8.0) : client OAuth fixe (créé par la migration « extension_chrome ») et
     * identifiant de l'extension, fixé par la clé publique de extension/manifest.json. Adresse de retour OAuth :
     * https://<identifiant>.chromiumapp.org/ (chrome.identity.launchWebAuthFlow).
     */
    'extension' => [
        'client_id' => '5abb6b46-4f73-4da8-a9d0-f1ea8ba36690',
        'chrome_id' => env('GAP_EXTENSION_CHROME_ID', 'jcpaiojbipgmhdldalbldmojbjibambc'),
        'scope' => 'chrono',
    ],

    /*
     * Google Agenda : canal de notifications de Google (webhook) ; faux = relecture planifiée seulement (15 minutes).
     */
    'calendar' => [
        'push' => (bool) env('GAP_CALENDAR_PUSH', true),
    ],

    /*
     * Sauvegarde de la base (sauvegarde:base) : dossier hors de l'application, donc hors du web et des mises en ligne.
     */
    'backup' => [
        'path' => env('GAP_BACKUP_PATH', dirname(base_path()).'/sauvegardes'),
        'days' => (int) env('GAP_BACKUP_DAYS', 30),
    ],

];
