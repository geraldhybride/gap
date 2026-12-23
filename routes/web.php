<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\CalendarConnectController;
use App\Http\Controllers\ClientNoteFileController;
use App\Http\Controllers\ExtensionDownloadController;
use App\Http\Controllers\GoogleCalendarWebhookController;
use App\Http\Controllers\ProjectFileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\TemporaryAccessController;
use Illuminate\Support\Facades\Route;

/*
 * L'application elle-même est le panneau Filament à la racine (App\Providers\Filament\GapPanelProvider).
 * Ici : la connexion par Google, la connexion de Google Agenda, ses notifications et le lien de secours du blocage
 * hors France.
 */

Route::middleware('guest')->group(function () {
    Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
});

// Retour de Google : connexion à GAP, ou connexion de l'agenda (compte déjà connecté, voir GoogleController::callback).
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');

// Google Agenda : accord (Réglages › Connexions) et notifications de Google (chemin ouvert, hors CSRF).
Route::get('/agenda/connexion', [CalendarConnectController::class, 'connect'])->name('calendar.connect');
Route::post('/webhooks/google-agenda', GoogleCalendarWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.google-calendar');

// Lien de secours : ouvre GAP 10 minutes à l'adresse du visiteur (chemin ouvert dans RestrictToFrance::OPEN_PATHS).
Route::get('/acces-secours/{token}', TemporaryAccessController::class)
    ->middleware('throttle:10,1')
    ->name('access.bypass');

// Notifications (0.7.0) : abonnement de l'appareil, depuis Réglages › Notifications (compte connecté).
Route::middleware('auth')->group(function () {
    Route::post('/notifications/abonnement', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('/notifications/abonnement', [PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:20,1')->name('push.unsubscribe');

    // Notes clients (0.7.8) : pièces jointes privées, jamais servies directement.
    Route::get('/clients/notes/{note}/fichiers/{index}', ClientNoteFileController::class)
        ->whereNumber('index')->name('notes.file');

    // Documents des projets (0.14.0) : même règle.
    Route::get('/projets/documents/{document}', ProjectFileController::class)
        ->whereNumber('document')->name('projects.file');

    // Extension Chrome des chronos (0.8.1) : téléchargement du dossier extension/ en .zip.
    Route::get('/reglages/extension-chrome.zip', ExtensionDownloadController::class)
        ->middleware('throttle:10,1')->name('extension.download');
});
