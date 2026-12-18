<?php

use App\Http\Controllers\Api\ExtensionController;
use App\Http\Middleware\EnsureExtensionAccess;
use Illuminate\Support\Facades\Route;

// Extension Chrome des chronos (0.8.0), hors du groupe « web » (ni session ni CSRF) : jeton OAuth du client de
// l'extension (Passport, « auth:api »), compte qui ouvre GAP, 120 appels par minute. Soumise au blocage hors France
// (appelée depuis le navigateur de Gérald).
Route::prefix('api/extension')->name('extension.')
    ->middleware(['auth:api', EnsureExtensionAccess::class, 'throttle:extension'])
    ->controller(ExtensionController::class)
    ->group(function () {
        Route::get('chronos', 'index')->name('chronos');
        Route::post('chronos', 'start')->name('start');
        Route::post('chronos/{chrono}/pause', 'pause')->whereNumber('chrono')->name('pause');
        Route::post('chronos/{chrono}/reprendre', 'resume')->whereNumber('chrono')->name('resume');
        Route::post('chronos/{chrono}/arreter', 'stop')->whereNumber('chrono')->name('stop');
        Route::get('taches', 'tasks')->name('tasks');
        Route::get('clients', 'clients')->name('clients');
    });
