<?php

use App\Http\Middleware\LimitConnectorAccounts;
use App\Http\Middleware\RestrictToFrance;
use App\Http\Middleware\SecurityHeaders;
use Filament\Facades\Filament;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Connecteur Claude (0.5.0) : serveur MCP et routes OAuth ; API de l'extension Chrome (0.8.0). Hors du
        // groupe « web ».
        then: function () {
            Route::group([], base_path('routes/mcp.php'));
            Route::group([], base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Blocage hors France, global : les pages de Filament n'utilisent pas le groupe « web ».
        $middleware->prepend(RestrictToFrance::class);
        // En-têtes de sécurité (0.21.1) : ajouté après, donc le plus à l'extérieur.
        $middleware->prepend(SecurityHeaders::class);
        // Adresses du connecteur Claude : jamais dans les écrans (posé aussi sur le panneau Filament).
        $middleware->web(append: [LimitConnectorAccounts::class]);
        // Notifications de Google Agenda (et des services des étapes suivantes) : protégées par leur propre jeton.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        // Page d'autorisation OAuth du connecteur Claude ouverte sans être connecté : connexion Google, puis retour
        // à cette page (GoogleController : redirect()->intended()).
        $middleware->redirectGuestsTo(fn () => Filament::getPanel('app')->getLoginUrl());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp', 'oauth/register', 'oauth/token') || $request->expectsJson(),
        );
    })->create();
