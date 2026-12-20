<?php

namespace App\Providers;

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
        $this->app->extend(HtmlSanitizerConfig::class, fn (HtmlSanitizerConfig $config) => $config
            ->allowAttribute('data-checked', allowedElements: 'li'));
    }
}
