<?php

namespace App\Providers;

use App\Models\AccessEvent;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Notes (0.9.0) : l'état des cases à cocher survit au nettoyage du HTML affiché.
        // Historique des accès (0.10.0) : déconnexion de GAP.
        Event::listen(Logout::class, fn (Logout $event) => AccessEvent::record('logout', extra: ['email' => $event->user?->email]));

        $this->app->extend(HtmlSanitizerConfig::class, fn (HtmlSanitizerConfig $config) => $config
            ->allowAttribute('data-checked', allowedElements: 'li'));
    }
}
