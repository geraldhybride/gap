<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\Client;
use App\Models\Objective;
use App\Models\Project;
use App\Models\Task;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Tâches, vue Kanban : colonnes par État ou par Suivi (choix retenu, « tasks.board_by ») ; glisser une carte dans
 * une autre colonne change sa valeur. Par État : Terminé ne montre que les 7 derniers jours, Archivé n'est pas affiché.
 * Par Suivi : tâches encore à faire seulement. Filtres facultatifs par client, par projet (0.13.1) et par objectif (0.16.1).
 */
class TaskBoard extends Page
{
    use EditsTasks;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?string $navigationLabel = 'Kanban';

    protected static ?string $title = 'Tâches';

    protected static ?string $slug = 'taches/kanban';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.task-board';

    #[Url(as: 'par')]
    public ?string $by = null;

    #[Url(as: 'client')]
    public ?int $clientId = null;

    #[Url(as: 'projet')]
    public ?int $projectId = null;

    #[Url(as: 'objectif')]
    public ?int $objectiveId = null;

    public function mount(): void
    {
        $user = auth()->user();
        if (! in_array($this->by, ['etat', 'suivi'], true)) {
            $this->by = $user?->preference('tasks.board_by', 'suivi') === 'etat' ? 'etat' : 'suivi';
        }
        $user?->rememberPreference('tasks.board_by', $this->by);
    }

    /** À chaque requête (client changé compris) : /taches ramènera ici. */
    public function dehydrate(): void
    {
        Tasks::remember('kanban', ['client' => $this->clientId, 'projet' => $this->projectId, 'objectif' => $this->objectiveId]);
    }

    public function updatedBy(): void
    {
        $this->by = $this->by === 'etat' ? 'etat' : 'suivi';
        auth()->user()?->rememberPreference('tasks.board_by', $this->by);
    }

    /**
     * Carte déposée dans une colonne : nouvelle valeur d'État ou de Suivi, puis ordre de la colonne (0.10.2) :
     * $order = identifiants des cartes de la colonne, dans l'ordre voulu (carte déposée comprise). Rang propre à la vue
     * (board_order_track ou board_order_state) ; les cartes sans rang suivent, par échéance.
     */
    public function move(int $task, string $value, array $order = []): void
    {
        $record = Task::findOrFail($task);

        if ($this->by === 'etat') {
            $state = TaskState::tryFrom($value);
            if (! $state) {
                return;
            }
            $record->state === $state || $record->update(['state' => $state]);
        } else {
            $track = TaskTrack::tryFrom($value);
            if (! $track) {
                return;
            }
            $record->track === $track || $record->update(['track' => $track]);
        }

        if (in_array($record->id, array_map('intval', $order), true)) {
            $field = $this->by === 'etat' ? 'state' : 'track';
            Task::applyOrder($order, $this->by === 'etat' ? 'board_order_state' : 'board_order_track', fn ($q) => $q->where($field, $value));
        }
    }

    /**
     * Projets du filtre (0.13.1) : ouverts, avec des tâches à faire, du client choisi, plus le projet déjà filtré. Un
     * projet supprimé ou d'un autre client que celui choisi quitte le filtre.
     *
     * @return array<int, string>
     */
    private function projectChoices(): array
    {
        $projects = Project::query()->with('client')
            ->when($this->clientId, fn ($q) => $q->where('client_id', $this->clientId))
            ->where(fn ($q) => $q->where(fn ($q) => $q->open()->has('openTasks'))->orWhere('id', $this->projectId ?? 0))
            ->orderBy('name')->get();
        if ($this->projectId && ! $projects->contains('id', $this->projectId)) {
            $this->projectId = null;
        }

        return $projects->mapWithKeys(fn (Project $p) => [$p->id => $p->name.($this->clientId ? '' : ' · '.$p->client->name)])->all();
    }

    protected function getViewData(): array
    {
        $projects = $this->projectChoices();
        $objectives = Objective::choices($this->objectiveId);
        if ($this->objectiveId && ! isset($objectives[$this->objectiveId])) {
            $this->objectiveId = null; // objectif supprimé
        }
        $query = Task::query()->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes')
            ->when($this->clientId, fn ($q) => $q->where('client_id', $this->clientId))
            ->when($this->projectId, fn ($q) => $q->where('project_id', $this->projectId))
            ->when($this->objectiveId, fn ($q) => $q->forObjective($this->objectiveId));
        // Ordre choisi par glisser-déposer d'abord (0.10.2), puis par échéance.
        $rank = $this->by === 'etat' ? 'board_order_state' : 'board_order_track';
        $query->orderByRaw($rank.' IS NULL')->orderBy($rank)
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('due_time')->orderBy('id');

        if ($this->by === 'etat') {
            $columns = collect([TaskState::Urgent, TaskState::NotStarted, TaskState::Waiting, TaskState::InProgress, TaskState::Done]);
            $tasks = $query->where(fn ($q) => $q->whereIn('state', TaskState::open())
                ->orWhere(fn ($q) => $q->where('state', TaskState::Done)->where('closed_at', '>=', now()->subDays(7))))->get();
            $grouped = $tasks->groupBy(fn (Task $t) => $t->state->value);
        } else {
            $columns = collect(TaskTrack::cases());
            $tasks = $query->open()->get();
            $grouped = $tasks->groupBy(fn (Task $t) => $t->track->value);
        }

        return [
            'columns' => $columns->map(fn (TaskState|TaskTrack $c) => [
                'value' => $c->value,
                'label' => $c->getLabel(),
                'color' => $c->getColor(),
                'tasks' => $grouped->get($c->value, collect()),
            ])->all(),
            'projects' => $projects,
            'objectives' => $objectives,
            'clients' => Client::query()->ordered()->whereHas('tasks', fn ($q) => $q->open())->pluck('name', 'id')->all(),
        ];
    }
}
