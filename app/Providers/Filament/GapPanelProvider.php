<?php

namespace App\Providers\Filament;

use App\Filament\GapNavigation;
use App\Filament\Pages\Auth\GoogleLogin;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\LimitConnectorAccounts;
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
 * Espace unique de GAP, à la racine de g.hybride.app. Apparence reprise du Labo de Hybride Manager : framboise #a21968
 * sur fond beige (public/css/gap/theme.css), barre de pictos (App\Filament\GapNavigation), recherche Ctrl+K.
 */
class GapPanelProvider extends PanelProvider
{
    /** Palette de GAP : framboise #a21968 (nuance 600), décidé le 13/12/2026 (avant : orange #f2542d, bleu #436bd7 puis #134b91, à la place du corail de Hybride Manager). Texte blanc sur #a21968 : contraste 7,3. */
    public const BRAND_PALETTE = [
        50 => 'oklch(0.975 0.0120 351.83)',
        100 => 'oklch(0.945 0.0280 351.83)',
        200 => 'oklch(0.895 0.0620 351.83)',
        300 => 'oklch(0.820 0.1050 351.83)',
        400 => 'oklch(0.720 0.1500 351.83)', // #ea7aaf
        500 => 'oklch(0.600 0.1850 351.83)',
        600 => 'oklch(0.4785 0.1820 351.83)', // #a21968
        700 => 'oklch(0.410 0.1600 351.83)',
        800 => 'oklch(0.350 0.1350 351.83)',
        900 => 'oklch(0.290 0.1050 351.83)',
        950 => 'oklch(0.220 0.0750 351.83)',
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
            // Idée pour GAP (0.8.11, App\Livewire\QuickIdea).
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => view('filament.gap.quick-idea-button')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.gap.quick-task')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.gap.quick-idea')->render())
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
                LimitConnectorAccounts::class,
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
