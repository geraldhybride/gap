<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Tasks\TaskResource;
use Filament\Pages\Page;

/**
 * Entrée de la rubrique Tâches (/taches) : rouvre la dernière page quittée (liste, kanban, semaine, terminées) avec
 * (0.12.0 : ou la vue Engagements) ses réglages de l'adresse (semaine affichée, client du kanban, période des terminées), retenus dans
 * users.preferences « tasks.view » et « tasks.query » (0.8.8). Chaque vue les note à chaque requête (dehydrate()).
 */
class Tasks extends Page
{
    protected static ?string $slug = 'taches';

    protected static ?string $title = 'Tâches';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.dashboard';

    public const VIEWS = ['engagements', 'liste', 'kanban', 'semaine', 'terminees'];

    public function mount(): void
    {
        $user = auth()->user();
        $query = $user?->preference('tasks.query', []);

        $this->redirect(self::viewUrl((string) $user?->preference('tasks.view', 'liste'), is_array($query) ? $query : []));
    }

    /** Réglages de l'adresse gardés pour chaque vue (les autres sont ignorés). */
    public const QUERY = [
        'kanban' => ['client', 'projet', 'objectif'], // par état / par suivi : déjà retenu à part (« tasks.board_by »)
        'semaine' => ['du'],
        'terminees' => ['jours'],
    ];

    public static function viewUrl(string $view, array $query = []): string
    {
        $query = array_filter(
            array_intersect_key($query, array_flip(self::QUERY[$view] ?? [])),
            fn ($value) => is_scalar($value) && $value !== '',
        );

        return match ($view) {
            'engagements' => TaskCommitments::getUrl(),
            'kanban' => TaskBoard::getUrl($query),
            'semaine' => TaskWeek::getUrl($query),
            'terminees' => TasksDone::getUrl($query),
            default => TaskResource::getUrl(),
        };
    }

    /** Note la vue affichée et ses réglages : /taches y ramènera. */
    public static function remember(string $view, array $query = []): void
    {
        if (! in_array($view, self::VIEWS, true)) {
            return;
        }

        $query = array_filter(
            array_intersect_key($query, array_flip(self::QUERY[$view] ?? [])),
            fn ($value) => $value !== null && $value !== '',
        );
        $user = auth()->user();
        $user?->rememberPreference('tasks.view', $view);
        $user?->rememberPreference('tasks.query', $query);
    }
}
