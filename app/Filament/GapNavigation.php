<?php

namespace App\Filament;

use App\Filament\Pages\Changelog;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Security;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

/**
 * Navigation de GAP, sur le modèle du Labo de Hybride Manager : une barre de pictos sur grand écran (vue
 * filament.gap.rail) et le même classement dans le menu latéral sur mobile. Une seule liste, sections() ;
 * « soon » = rubrique des étapes suivantes du cahier des charges (grisée). Un nouvel écran se range ici.
 */
final class GapNavigation
{
    /** @return list<array{key: string, label: string, icon: mixed, screens?: list<class-string>, soon?: bool}> */
    public static function sections(): array
    {
        return [
            ['key' => 'home', 'label' => 'Accueil', 'icon' => Heroicon::OutlinedHome, 'screens' => [Dashboard::class]],
            ['key' => 'tasks', 'label' => 'Tâches', 'icon' => Heroicon::OutlinedClipboardDocumentCheck, 'soon' => true],
            ['key' => 'clients', 'label' => 'Clients', 'icon' => Heroicon::OutlinedBuildingOffice2, 'soon' => true],
            ['key' => 'time', 'label' => 'Temps', 'icon' => Heroicon::OutlinedClock, 'soon' => true],
            ['key' => 'agenda', 'label' => 'Agenda', 'icon' => Heroicon::OutlinedCalendarDays, 'soon' => true],
            ['key' => 'agents', 'label' => 'Agents', 'icon' => Heroicon::OutlinedSparkles, 'soon' => true],
        ];
    }

    /** Rubrique du bas de la barre. */
    public static function administration(): array
    {
        return ['key' => 'admin', 'label' => 'Réglages', 'icon' => Heroicon::OutlinedCog6Tooth, 'screens' => [Security::class, Changelog::class]];
    }

    /** Données de la barre : rubriques prêtes à afficher (écrans accessibles, écran courant allumé). */
    public static function rail(): array
    {
        $prepare = function (array $section): ?array {
            if ($section['soon'] ?? false) {
                return $section + ['items' => [], 'active' => false];
            }

            $items = self::items($section['screens']);
            if ($items === []) {
                return null;
            }

            return $section + [
                'items' => array_map(fn (NavigationItem $item) => [
                    'label' => $item->getLabel(),
                    'icon' => $item->getIcon(),
                    'url' => $item->getUrl(),
                    'active' => $item->isActive(),
                ], $items),
                'active' => (bool) array_filter($items, fn (NavigationItem $item) => $item->isActive()),
            ];
        };

        return [
            'main' => array_values(array_filter(array_map($prepare, self::sections()))),
            'admin' => $prepare(self::administration()),
        ];
    }

    /** Menu latéral sur mobile : même classement, rubriques à venir grisées. */
    public static function build(NavigationBuilder $builder): NavigationBuilder
    {
        $items = [];
        $groups = [];

        foreach ([...self::sections(), self::administration()] as $section) {
            if ($section['soon'] ?? false) {
                $groups[] = NavigationGroup::make($section['label'])
                    ->collapsible(false)
                    ->extraSidebarAttributes(['class' => 'lb-nav-soon', 'aria-disabled' => 'true'])
                    ->items([NavigationItem::make('Bientôt disponible')->icon($section['icon'])->url(null)
                        ->extraAttributes(['class' => 'lb-nav-soon'])]);

                continue;
            }

            $screens = self::items($section['screens']);

            if (count($section['screens']) === 1) {
                $items = [...$items, ...array_map(fn (NavigationItem $item) => $item->label($section['label'])->icon($section['icon'])->group(null), $screens)];
            } elseif ($screens !== []) {
                $groups[] = NavigationGroup::make($section['label'])
                    ->items(array_map(fn (NavigationItem $item) => $item->group(null), $screens));
            }
        }

        return $builder->items($items)->groups($groups);
    }

    /**
     * @param  list<class-string>  $screens
     * @return list<NavigationItem>
     */
    private static function items(array $screens): array
    {
        $items = [];

        foreach ($screens as $screen) {
            if ($screen::canAccess()) {
                array_push($items, ...$screen::getNavigationItems());
            }
        }

        return $items;
    }
}
