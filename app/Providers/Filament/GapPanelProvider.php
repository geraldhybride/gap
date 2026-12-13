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
 * Espace unique de GAP, à la racine de g.hybride.app. Apparence reprise du Labo de Hybride Manager : orange #f2542d
 * sur fond beige (public/css/gap/theme.css), barre de pictos (App\Filament\GapNavigation), recherche Ctrl+K.
 */
class GapPanelProvider extends PanelProvider
{
    /** Palette de GAP : orange #f2542d (nuance 600), décidé le 13/12/2026 (avant : bleu #436bd7 puis #134b91, à la place du corail de Hybride Manager). Nuances claires un peu moins saturées pour rester dans la gamme sRGB. */
    public const BRAND_PALETTE = [
        50 => 'oklch(0.972 0.0125 34.78)',
        100 => 'oklch(0.940 0.0270 34.78)',
        200 => 'oklch(0.890 0.0540 34.78)',
        300 => 'oklch(0.830 0.0880 34.78)',
        400 => 'oklch(0.760 0.1300 34.78)', // #f89178
        500 => 'oklch(0.705 0.1830 34.78)',
        600 => 'oklch(0.6558 0.2008 34.78)', // #f2542d
        700 => 'oklch(0.575 0.1850 34.78)',
        800 => 'oklch(0.485 0.1550 34.78)',
        900 => 'oklch(0.400 0.1200 34.78)',
        950 => 'oklch(0.300 0.0850 34.78)',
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
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.gap.pwa')->render())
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
