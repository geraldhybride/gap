<?php

namespace App\Providers\Filament;

use App\Filament\GapNavigation;
use App\Filament\Pages\Auth\GoogleLogin;
use App\Filament\Pages\Dashboard;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Espace unique de GAP, à la racine de g.hybride.app. Apparence reprise du Labo de Hybride Manager : bleu #134b91
 * sur fond beige (public/css/gap/theme.css), barre de pictos (App\Filament\GapNavigation), recherche Ctrl+K.
 */
class GapPanelProvider extends PanelProvider
{
    /** Palette de GAP : bleu #134b91 (nuance 600), décidé le 12/12/2026 à la place du corail de Hybride Manager. */
    public const BRAND_PALETTE = [
        50 => 'oklch(0.970 0.0140 256.56)',
        100 => 'oklch(0.935 0.0300 256.56)',
        200 => 'oklch(0.880 0.0550 256.56)',
        300 => 'oklch(0.800 0.0850 256.56)',
        400 => 'oklch(0.690 0.1150 256.56)',
        500 => 'oklch(0.560 0.1350 256.56)',
        600 => 'oklch(0.4192 0.1288 256.56)', // #134b91
        700 => 'oklch(0.370 0.1150 256.56)',
        800 => 'oklch(0.320 0.0980 256.56)',
        900 => 'oklch(0.270 0.0800 256.56)',
        950 => 'oklch(0.210 0.0600 256.56)',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('')
            ->login(GoogleLogin::class)
            ->defaultThemeMode(ThemeMode::Light)
            ->brandName('GAP')
            ->brandLogo(fn (): string => asset('images/logo-hybride-conseil.png'))
            ->darkModeBrandLogo(fn (): string => asset('images/logo-hybride-conseil-dark.png'))
            ->brandLogoHeight(fn (): string => request()->routeIs('filament.app.auth.*') ? '4rem' : '2.25rem')
            ->colors(['primary' => self::BRAND_PALETTE])
            ->font('DM Sans')
            ->maxContentWidth('full')
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => GapNavigation::build($builder))
            ->renderHook(PanelsRenderHook::LAYOUT_START, fn (): string => view('filament.gap.rail')->render())
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (): string => view('filament.gap.section-tabs')->render())
            // Saisie rapide d'une tâche : bouton de la barre du haut et touche N (App\Livewire\QuickTask).
            // Chrono en cours (App\Livewire\RunningTimer), avant le bouton de saisie rapide.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => view('filament.gap.running-timer')->render())
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => view('filament.gap.quick-task-button')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.gap.quick-task')->render())
            ->globalSearchKeyBindings(['mod+k'])
            ->globalSearchFieldKeyBindingSuffix()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.gap.favicons')->render())
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.gap.theme')->render())
            ->renderHook(PanelsRenderHook::SIDEBAR_LOGO_AFTER, fn (): string => view('filament.gap.brand-name')->render())
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): string => view('filament.gap.brand-name')->render())
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
