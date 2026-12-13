<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Filament\Resources\Agents\AgentResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Agent;
use App\Models\AgentReport;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use App\Services\Time\TimeStats;
use App\Services\Time\TimeTracker;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Accueil (0.7.5, demande de l'utilisateur : déroulé des étapes retiré) : chiffres du jour, tâches du jour et en
 * retard, agenda du jour, 7 prochains jours, Inbox à trier, temps de la semaine par client, tâches terminées et
 * agents. Chaque bloc renvoie vers l'écran détaillé (liste des tâches filtrée par l'adresse, Temps, Agents).
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Accueil';

    protected static ?string $title = 'Accueil';

    protected string $view = 'filament.pages.dashboard';

    /** Lignes affichées au plus dans chaque liste de l'accueil. */
    public const LIST_LIMIT = 8;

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

    /** Liste des tâches filtrée par l'adresse ; les états ouverts sont toujours donnés (sinon le filtre par défaut saute). */
    public static function tasksUrl(array $filters = []): string
    {
        $filters['state'] ??= ['values' => array_map(fn (TaskState $s) => $s->value, TaskState::open())];

        return TaskResource::getUrl('index', ['filters' => $filters]);
    }

    /** Fiche d'une tâche, ouverte par-dessus la liste. */
    public static function taskUrl(Task $task): string
    {
        return TaskResource::getGlobalSearchResultUrl($task);
    }

    protected function getViewData(): array
    {
        $today = CarbonImmutable::today();
        $week = new TimeStats(...TimeStats::period('semaine', $today));
        $open = fn (): Builder => Task::query()->open()->with('client');

        $focus = $open()->whereDate('due_on', '<=', $today)
            ->orderBy('due_on')->orderByRaw('due_time IS NULL')->orderBy('due_time')->orderBy('id');
        $upcoming = $open()->whereDate('due_on', '>', $today)->whereDate('due_on', '<=', $today->addDays(7))
            ->orderBy('due_on')->orderByRaw('due_time IS NULL')->orderBy('due_time')->orderBy('id');
        $inbox = $open()->where('track', TaskTrack::Inbox)->latest('created_at')->latest('id');

        $byClient = collect($week->byClient());

        return [
            'today' => (new TimeStats($today, $today->addDay()))->totals(),
            'week' => $week->totals(),
            'timer' => app(TimeTracker::class)->running(),
            'late' => Task::query()->open()->whereDate('due_on', '<', $today)->count(),
            'dueToday' => Task::query()->open()->whereDate('due_on', $today)->count(),
            'timeUrl' => TimeReport::getUrl(),
            'calendar' => CalendarSettings::connected(),
            'agenda' => CalendarEvent::query()->with('task')->where('starts_at', '<', $today->addDay())->where('ends_at', '>', $today)
                ->orderByDesc('all_day')->orderBy('starts_at')->get(),
            'weekUrl' => TaskWeek::getUrl(),
            'focus' => (clone $focus)->limit(self::LIST_LIMIT)->get(),
            'focusCount' => (clone $focus)->count(),
            'upcoming' => (clone $upcoming)->limit(self::LIST_LIMIT)->get(),
            'upcomingCount' => (clone $upcoming)->count(),
            'inbox' => (clone $inbox)->limit(5)->get(),
            'inboxCount' => (clone $inbox)->count(),
            'lateUrl' => self::tasksUrl(['due' => ['value' => 'late']]),
            'todayUrl' => self::tasksUrl(['due' => ['value' => 'today']]),
            'inboxUrl' => self::tasksUrl(['track' => ['values' => [TaskTrack::Inbox->value]]]),
            'listUrl' => self::tasksUrl(),
            'clients' => $byClient->take(5)->all(),
            'clientsMax' => (int) ($byClient->max('minutes') ?: 0),
            'flow' => $week->flow(),
            'reports' => AgentReport::query()->latest('created_at')->latest('id')->limit(3)->get(),
            'unread' => AgentReport::query()->whereNull('read_at')->count(),
            'reportsUrl' => AgentReportResource::getUrl(),
            'nextAgent' => Agent::query()->where('enabled', true)->whereNotNull('next_run_at')->orderBy('next_run_at')->first(),
            'agentsUrl' => AgentResource::getUrl(),
        ];
    }
}
