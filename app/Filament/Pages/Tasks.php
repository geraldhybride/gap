<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Tasks\TaskResource;
use Filament\Pages\Page;

/**
 * Entrée de la rubrique Tâches (/taches) : ouvre la dernière vue choisie (liste, kanban, semaine, terminées),
 * retenue dans users.preferences « tasks.view ».
 */
class Tasks extends Page
{
    protected static ?string $slug = 'taches';

    protected static ?string $title = 'Tâches';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.dashboard';

    public const VIEWS = ['liste', 'kanban', 'semaine', 'terminees'];

    public function mount(): void
    {
        $this->redirect(self::viewUrl((string) auth()->user()?->preference('tasks.view', 'liste')));
    }

    public static function viewUrl(string $view): string
    {
        return match ($view) {
            'kanban' => TaskBoard::getUrl(),
            'semaine' => TaskWeek::getUrl(),
            'terminees' => TasksDone::getUrl(),
            default => TaskResource::getUrl(),
        };
    }

    public static function remember(string $view): void
    {
        if (in_array($view, self::VIEWS, true)) {
            auth()->user()?->rememberPreference('tasks.view', $view);
        }
    }
}
