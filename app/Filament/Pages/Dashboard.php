<?php

namespace App\Filament\Pages;

use App\Enums\ObjectiveStatus;
use App\Enums\RequestStatus;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Filament\Resources\Agents\AgentResource;
use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\FeatureRequests\FeatureRequestResource;
use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Agent;
use App\Models\AgentReport;
use App\Models\CalendarEvent;
use App\Models\ClientNote;
use App\Models\FeatureRequest;
use App\Models\Objective;
use App\Models\Task;
use App\Models\User;
use App\Services\Calendar\CalendarSettings;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Time\TimeStats;
use App\Services\Time\TimeTracker;
use App\Support\DashboardCards;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Accueil. 0.7.5 : déroulé des étapes retiré, blocs du jour. 0.7.6 (demande de l'utilisateur, « comme Hybride
 * Manager ») : cartes au choix (App\Support\DashboardCards), une vue par carte dans filament/pages/dashboard/<clé>,
 * mode personnalisation sur place (« Personnaliser » → $editing ; ordre et affichage tenus par Alpine, envoyés à
 * saveLayout() à l'enregistrement ; réserve des cartes masquées).
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Accueil';

    protected static ?string $title = 'Accueil';

    protected string $view = 'filament.pages.dashboard';

    /** Lignes affichées au plus dans chaque liste de l'accueil. */
    public const LIST_LIMIT = 8;

    public bool $editing = false;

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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('customize')->label('Personnaliser')->icon(Heroicon::OutlinedSquares2x2)->color('gray')
                ->visible(fn () => ! $this->editing)
                ->action(fn () => $this->editing = true),
        ];
    }

    public function stopEditing(): void
    {
        $this->editing = false;
    }

    /**
     * Enregistre les cartes affichées, dans l'ordre. $isDefault : disposition par défaut rétablie sans autre changement,
     * la disposition personnelle est donc oubliée.
     *
     * @param  list<string>  $visible
     */
    public function saveLayout(array $visible, bool $isDefault = false): void
    {
        if (! $this->editing) {
            return;
        }
        DashboardCards::save($this->user(), $isDefault ? null : $visible);
        $this->editing = false;
        Notification::make()->title('Accueil enregistré')->success()->send();
    }

    /** Liste des tâches filtrée par l'adresse ; les états ouverts sont donnés par défaut (sinon le filtre par défaut saute). */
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

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    /** @return array<string, mixed> */
    private function editor(): array
    {
        $user = $this->user();
        $cards = [];
        foreach (array_diff(array_keys(DashboardCards::CARDS), DashboardCards::PINNED) as $key) {
            $cards[$key] = [
                'label' => DashboardCards::label($key),
                'description' => DashboardCards::description($key),
                'columns' => DashboardCards::columns($key),
                'group' => DashboardCards::group($key),
                'available' => DashboardCards::available($key),
            ];
        }

        return [
            'order' => DashboardCards::chosen($user),
            'default' => DashboardCards::DEFAULT,
            'isDefault' => ! DashboardCards::hasPersonalLayout($user),
            'cards' => $cards,
            'groups' => DashboardCards::groups(),
        ];
    }

    protected function getViewData(): array
    {
        $today = CarbonImmutable::today();
        $week = new TimeStats(...TimeStats::period('semaine', $today));
        $open = fn (): Builder => Task::query()->open()->with('client');
        $byDue = fn (Builder $q): Builder => $q->orderBy('due_on')->orderByRaw('due_time IS NULL')->orderBy('due_time')->orderBy('id');

        $focus = $byDue($open()->whereDate('due_on', '<=', $today));
        $upcoming = $byDue($open()->whereDate('due_on', '>', $today)->whereDate('due_on', '<=', $today->addDays(7)));
        $inbox = $open()->where('track', TaskTrack::Inbox)->latest('created_at')->latest('id');
        $urgent = $byDue($open()->where('state', TaskState::Urgent));
        $waiting = $byDue($open()->where(fn (Builder $q) => $q->where('state', TaskState::Waiting)->orWhere('track', TaskTrack::Waiting)));
        $byClient = collect($week->byClient());

        return [
            'cards' => DashboardCards::visible($this->user()),
            'objectives' => Objective::query()->where('status', ObjectiveStatus::Active)
                ->orderByRaw('target_on IS NULL')->orderBy('target_on')->orderBy('name')->limit(self::LIST_LIMIT)->get(),
            'objectivesUrl' => ObjectiveResource::getUrl(),
            'commitments' => CommitmentPlanner::current(),
            'commitmentsUrl' => TaskCommitments::getUrl(),
            'toQualify' => CommitmentPlanner::toQualify(),
            'editor' => $this->editing ? $this->editor() : null,
            'today' => (new TimeStats($today, $today->addDay()))->totals(),
            'week' => $week->totals(),
            'month' => (new TimeStats(...TimeStats::period('mois', $today)))->totals(),
            'year' => (new TimeStats(...TimeStats::period('annee', $today)))->totals(),
            'forgotten' => app(TimeTracker::class)->open()->filter->isForgotten()->values(),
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
            'urgent' => (clone $urgent)->limit(self::LIST_LIMIT)->get(),
            'urgentCount' => (clone $urgent)->count(),
            'waiting' => (clone $waiting)->limit(self::LIST_LIMIT)->get(),
            'waitingCount' => (clone $waiting)->count(),
            'lateUrl' => self::tasksUrl(['due' => ['value' => 'late']]),
            'todayUrl' => self::tasksUrl(['due' => ['value' => 'today']]),
            'inboxUrl' => self::tasksUrl(['track' => ['values' => [TaskTrack::Inbox->value]]]),
            'urgentUrl' => self::tasksUrl(['state' => ['values' => [TaskState::Urgent->value]]]),
            'waitingUrl' => self::tasksUrl(['track' => ['values' => [TaskTrack::Waiting->value]]]),
            'listUrl' => self::tasksUrl(),
            'doneUrl' => TasksDone::getUrl(),
            'clients' => $byClient->take(5)->all(),
            'clientsMax' => (int) ($byClient->max('minutes') ?: 0),
            'flow' => $week->flow(),
            'reports' => AgentReport::query()->latest('created_at')->latest('id')->limit(3)->get(),
            'unread' => AgentReport::query()->whereNull('read_at')->count(),
            'reportsUrl' => AgentReportResource::getUrl(),
            'nextAgent' => Agent::query()->where('enabled', true)->whereNotNull('next_run_at')->orderBy('next_run_at')->first(),
            'agentsUrl' => AgentResource::getUrl(),
            'ideas' => FeatureRequest::query()->where('status', RequestStatus::Requested)->latest('created_at')->latest('id')->limit(5)->get(),
            'ideasCount' => FeatureRequest::query()->where('status', RequestStatus::Requested)->count(),
            'ideasActive' => FeatureRequest::query()->whereIn('status', [RequestStatus::Accepted, RequestStatus::InProgress])->count(),
            'ideasUrl' => FeatureRequestResource::getUrl().'?tab=a-trier',
            'favoriteNotes' => ClientNote::query()->favorites()->with('client')->orderByDesc('favorited_at')->limit(self::LIST_LIMIT)->get(),
            'favoriteNotesCount' => ClientNote::query()->favorites()->count(),
            'favoriteNotesUrl' => ClientNoteResource::getUrl().'?tab=favoris',
            'ideasActiveUrl' => FeatureRequestResource::getUrl().'?tab=ouvertes',
        ];
    }
}
