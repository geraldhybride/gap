<?php

namespace App\Filament;

use App\Filament\Pages\Changelog;
use App\Filament\Pages\Connections;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\NotificationSettings;
use App\Filament\Pages\Security;
use App\Filament\Pages\Stats\StatsAgenda;
use App\Filament\Pages\Stats\StatsAgents;
use App\Filament\Pages\Stats\StatsClients;
use App\Filament\Pages\Stats\StatsCommitments;
use App\Filament\Pages\Stats\StatsNotes;
use App\Filament\Pages\Stats\StatsOverview;
use App\Filament\Pages\Stats\StatsProjects;
use App\Filament\Pages\Stats\StatsTasks;
use App\Filament\Pages\Stats\StatsTime;
use App\Filament\Pages\TaskBoard;
use App\Filament\Pages\TaskCommitments;
use App\Filament\Pages\Tasks;
use App\Filament\Pages\TasksDone;
use App\Filament\Pages\TaskSettings;
use App\Filament\Pages\TaskWeek;
use App\Filament\Pages\TimeReport;
use App\Filament\Resources\AccessEvents\AccessEventResource;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Filament\Resources\Agents\AgentResource;
use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\FeatureRequests\FeatureRequestResource;
use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\TaskOptions\TaskOptionResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Filament\Resources\TimeEntries\TimeEntryResource;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

/**
 * Navigation de GAP, sur le modèle du Labo de Hybride Manager : une barre de pictos sur grand écran (vue
 * filament.gap.rail), des onglets entre les écrans d'une rubrique (vue filament.gap.section-tabs) et le même
 * classement dans le menu latéral sur mobile. Une seule liste, sections() ; « soon » = étape à venir (grisée) ;
 * « hub » = page d'entrée de la rubrique (Tâches : dernière vue choisie). Un nouvel écran se range ici.
 */
final class GapNavigation
{
    /** @return list<array<string, mixed>> */
    public static function sections(): array
    {
        return [
            ['key' => 'home', 'label' => 'Accueil', 'icon' => Heroicon::OutlinedHome, 'screens' => [Dashboard::class]],
            ['key' => 'tasks', 'label' => 'Tâches', 'icon' => Heroicon::OutlinedClipboardDocumentCheck, 'hub' => Tasks::class,
                'screens' => [TaskCommitments::class, TaskResource::class, TaskBoard::class, TaskWeek::class, TasksDone::class]],
            ['key' => 'notes', 'label' => 'Notes', 'icon' => Heroicon::OutlinedPencilSquare, 'screens' => [ClientNoteResource::class]],
            ['key' => 'objectives', 'label' => 'Objectifs', 'icon' => Heroicon::OutlinedTrophy, 'screens' => [ObjectiveResource::class]],
            ['key' => 'projects', 'label' => 'Projets', 'icon' => Heroicon::OutlinedFolder, 'screens' => [ProjectResource::class]],
            ['key' => 'time', 'label' => 'Temps', 'icon' => Heroicon::OutlinedClock, 'hub' => TimeReport::class,
                'screens' => [TimeReport::class, TimeEntryResource::class]],
            ['key' => 'stats', 'label' => 'Statistiques', 'icon' => Heroicon::OutlinedChartBarSquare, 'hub' => StatsOverview::class,
                'screens' => [StatsOverview::class, StatsTasks::class, StatsTime::class, StatsCommitments::class, StatsProjects::class, StatsClients::class,
                    StatsAgenda::class, StatsNotes::class, StatsAgents::class]],
            ['key' => 'agents', 'label' => 'Agents', 'icon' => Heroicon::OutlinedSparkles,
                'screens' => [AgentResource::class, AgentRunResource::class, AgentReportResource::class, ActivityLogResource::class]],
            ['key' => 'clients', 'label' => 'Clients', 'icon' => Heroicon::OutlinedBuildingOffice2, 'screens' => [ClientResource::class]],
        ];
    }

    /** Rubrique du bas de la barre. */
    public static function administration(): array
    {
        return ['key' => 'admin', 'label' => 'Réglages', 'icon' => Heroicon::OutlinedCog6Tooth,
            'screens' => [Connections::class, NotificationSettings::class, TaskSettings::class, TaskOptionResource::class, Security::class, AccessEventResource::class, Changelog::class, FeatureRequestResource::class]];
    }

    /** Clé de la rubrique de l'écran affiché (null hors rubrique), pour le bouton « Idée ». */
    public static function currentKey(): ?string
    {
        foreach ([...self::sections(), self::administration()] as $section) {
            if (($prepared = self::prepare($section)) && $prepared['active']) {
                return $section['key'];
            }
        }

        return null;
    }

    /** Données de la barre : rubriques prêtes à afficher (écrans accessibles, écran courant allumé). */
    public static function rail(): array
    {
        return [
            'main' => array_values(array_filter(array_map(self::prepare(...), self::sections()))),
            'admin' => self::prepare(self::administration()),
        ];
    }

    /** Onglets de la rubrique de l'écran affiché (rubrique de plusieurs écrans seulement), sinon null. */
    public static function tabs(): ?array
    {
        foreach ([...self::sections(), self::administration()] as $section) {
            $prepared = self::prepare($section);
            if ($prepared && count($prepared['items']) > 1 && $prepared['active']) {
                return ['label' => $prepared['label'], 'items' => $prepared['items']];
            }
        }

        return null;
    }

    private static function prepare(array $section): ?array
    {
        if ($section['soon'] ?? false) {
            return $section + ['items' => [], 'active' => false];
        }

        $items = self::items($section['screens']);
        if ($items === []) {
            return null;
        }

        $prepared = $section + [
            'items' => array_map(fn (NavigationItem $item) => [
                'label' => $item->getLabel(),
                'icon' => $item->getIcon(),
                'url' => $item->getUrl(),
                'active' => $item->isActive(),
            ], $items),
            'active' => (bool) array_filter($items, fn (NavigationItem $item) => $item->isActive()),
        ];
        if (isset($section['hub'])) {
            $prepared['url'] = $section['hub']::getUrl();
        }

        return $prepared;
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
