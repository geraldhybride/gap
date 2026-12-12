<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\Task;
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
        Tasks::remember('terminees');
        $this->days = array_key_exists($this->days, self::PERIODS) ? $this->days : 30;
    }

    /** « 3 j », « 5 h », « 12 min » : durée de la création à la clôture. */
    public static function leadTime(Task $task): ?string
    {
        if (! $task->closed_at || ! $task->created_at) {
            return null;
        }
        $minutes = (int) $task->created_at->diffInMinutes($task->closed_at, true);

        return match (true) {
            $minutes >= 1440 => round($minutes / 1440, $minutes < 14400 ? 1 : 0).' j',
            $minutes >= 60 => round($minutes / 60).' h',
            default => $minutes.' min',
        };
    }

    protected function getViewData(): array
    {
        $days = array_key_exists($this->days, self::PERIODS) ? $this->days : 30;
        $tasks = Task::query()->with(['client', 'type'])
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
