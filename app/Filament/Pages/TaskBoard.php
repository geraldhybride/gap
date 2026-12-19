<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\Client;
use App\Models\Task;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Tâches, vue Kanban : colonnes par État ou par Suivi (choix retenu, « tasks.board_by ») ; glisser une carte dans
 * une autre colonne change sa valeur. Par État : Terminé ne montre que les 7 derniers jours, Archivé n'est pas affiché.
 * Par Suivi : tâches encore à faire seulement. Filtre facultatif par client.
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
        Tasks::remember('kanban', ['client' => $this->clientId]);
    }

    public function updatedBy(): void
    {
        $this->by = $this->by === 'etat' ? 'etat' : 'suivi';
        auth()->user()?->rememberPreference('tasks.board_by', $this->by);
    }

    /** Carte déposée dans une colonne : nouvelle valeur d'État ou de Suivi. */
    public function move(int $task, string $value): void
    {
        $record = Task::findOrFail($task);

        if ($this->by === 'etat') {
            $state = TaskState::tryFrom($value);
            $state && $record->update(['state' => $state]);
        } else {
            $track = TaskTrack::tryFrom($value);
            $track && $record->update(['track' => $track]);
        }
    }

    protected function getViewData(): array
    {
        $query = Task::query()->with(['client', 'type'])->withSum('timeEntries', 'minutes')
            ->when($this->clientId, fn ($q) => $q->where('client_id', $this->clientId))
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
            'clients' => Client::query()->ordered()->whereHas('tasks', fn ($q) => $q->open())->pluck('name', 'id')->all(),
        ];
    }
}
