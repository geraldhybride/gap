<?php

namespace App\Filament\Pages;

use App\Models\CalendarEvent;
use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use App\Services\Time\TimeStats;
use App\Services\Time\TimeTracker;
use App\Support\AppVersion;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Accueil. Étape 1 (socle) : bienvenue et avancement des huit étapes du cahier des charges ; les tâches du jour,
 * le temps et l'agenda viendront ici aux étapes suivantes.
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Accueil';

    protected static ?string $title = 'Accueil';

    protected string $view = 'filament.pages.dashboard';

    /** Étapes du cahier des charges (10/12/2026) : version => [nom, contenu]. */
    public const STEPS = [
        '0.1.0' => ['Socle', 'Connexion Google, thème, blocage hors France, lien de secours, déploiement'],
        '0.2.0' => ['Clients et tâches', 'Clients reliés à Hybride Manager, tâches, liste, kanban, semaine, reprise Notion'],
        '0.3.0' => ['Temps passé', 'Chrono, saisie à la main, facturable ou non, touch time, lead time'],
        '0.4.0' => ['Google Agenda', 'Lecture, créneaux, synchronisation dans les deux sens'],
        '0.5.0' => ['Connecteur Claude', 'Serveur MCP en lecture et en écriture'],
        '0.6.0' => ['Agents', 'Tâches planifiées de claude.ai : lancer, programmer, comptes rendus'],
        '0.7.0' => ['Mobile', 'Application installable, notifications'],
        '0.8.0' => ['WhatsApp', 'Échanges en langage naturel, point du matin'],
    ];

    public function getHeading(): string|Htmlable
    {
        $name = explode(' ', (string) auth()->user()?->name)[0] ?: 'Gérald';

        return 'Bonjour '.$name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return now()->translatedFormat('l j F Y');
    }

    public function getWidgets(): array
    {
        return [];
    }

    protected function getViewData(): array
    {
        $current = AppVersion::number();

        $today = CarbonImmutable::today();

        return [
            'today' => (new TimeStats($today, $today->addDay()))->totals(),
            'week' => (new TimeStats(...TimeStats::period('semaine', $today)))->totals(),
            'timer' => app(TimeTracker::class)->running(),
            'late' => Task::query()->open()->whereDate('due_on', '<', $today)->count(),
            'dueToday' => Task::query()->open()->whereDate('due_on', $today)->count(),
            'timeUrl' => TimeReport::getUrl(),
            'calendar' => CalendarSettings::connected(),
            'agenda' => CalendarEvent::query()->with('task')->where('starts_at', '<', $today->addDay())->where('ends_at', '>', $today)
                ->orderByDesc('all_day')->orderBy('starts_at')->get(),
            'weekUrl' => TaskWeek::getUrl(),
            'steps' => collect(self::STEPS)->map(fn (array $step, string $version) => [
                'version' => $version,
                'name' => $step[0],
                'text' => $step[1],
                'state' => version_compare($version, $current, '<') ? 'done' : ($version === $current ? 'current' : 'next'),
            ])->values()->all(),
        ];
    }
}
