<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\Task;
use App\Support\Duration;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Tâches, vue Terminées : tâches terminées groupées par jour de clôture, les plus récentes d'abord, sur 7, 30 ou
 * 90 jours, avec le lead time (de la création à la clôture).
 */
class TasksDone extends Page
{
    use EditsTasks;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static ?string $navigationLabel = 'Terminées';

    protected static ?string $title = 'Tâches';

    protected static ?string $slug = 'taches/terminees';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.tasks-done';

    public const PERIODS = [7 => '7 jours', 30 => '30 jours', 90 => '90 jours'];

    #[Url(as: 'jours')]
    public int $days = 30;

    public function mount(): void
    {
        $this->days = array_key_exists($this->days, self::PERIODS) ? $this->days : 30;
    }

    /** À chaque requête (période changée comprise) : /taches ramènera ici. */
    public function dehydrate(): void
    {
        Tasks::remember('terminees', ['jours' => $this->days === 30 ? null : $this->days]);
    }

    /** « 3 j », « 5 h 00 », « 12 min » : durée de la création à la clôture. */
    public static function leadTime(Task $task): ?string
    {
        return $task->closed_at ? Duration::long($task->leadMinutes()) : null;
    }

    protected function getViewData(): array
    {
        $days = array_key_exists($this->days, self::PERIODS) ? $this->days : 30;
        $tasks = Task::query()->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes')
            ->where('state', TaskState::Done)
            ->where('closed_at', '>=', now()->subDays($days)->startOfDay())
            ->orderByDesc('closed_at')->get();

        return [
            'groups' => $tasks->groupBy(fn (Task $t) => $t->closed_at->timezone(config('app.timezone'))->toDateString())
                ->map(fn ($group, $date) => [
                    'label' => CarbonImmutable::parse($date)->translatedFormat('l j F Y'),
                    'tasks' => $group,
                ])->values()->all(),
            'total' => $tasks->count(),
        ];
    }
}
