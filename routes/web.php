<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\TemporaryAccessController;
use Illuminate\Support\Facades\Route;

/*
 * L'application elle-même est le panneau Filament à la racine (App\Providers\Filament\GapPanelProvider).
 * Ici : la connexion par Google et le lien de secours du blocage hors France.
 */

Route::middleware('guest')->group(function () {
    Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});

// Lien de secours : ouvre GAP 10 minutes à l'adresse du visiteur (chemin ouvert dans RestrictToFrance::OPEN_PATHS).
Route::get('/acces-secours/{token}', TemporaryAccessController::class)
    ->middleware('throttle:10,1')
    ->name('access.bypass');
