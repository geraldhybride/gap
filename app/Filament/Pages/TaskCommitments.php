<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\Task;
use App\Services\Commitments\Capacity;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Commitments\Track;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Tâches, vue Engagements (0.12.0, premier onglet de la rubrique) : situation d'ensemble (capacité, reste à faire,
 * heures de trop), charge des 6 semaines à venir face à la capacité, engagements triés du plus grave au moins grave, et
 * tâches « à qualifier » (échéances d'avant la 0.12.0, revues une par une : prendre l'engagement, ou « pas un
 * engagement »), et bilan des engagements tenus (0.12.1, Track). Calcul : App\Services\Commitments\CommitmentPlanner.
 */
class TaskCommitments extends Page
{
    use EditsTasks;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $navigationLabel = 'Engagements';

    protected static ?string $title = 'Tâches';

    protected static ?string $slug = 'taches/engagements';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.task-commitments';

    public function dehydrate(): void
    {
        Tasks::remember('engagements');
    }

    /** « Pas un engagement » : la tâche quitte la liste à qualifier, son échéance reste un jour prévu. */
    public function notCommitment(int $task): void
    {
        $record = Task::findOrFail($task);
        $record->forceFill(['to_qualify' => false])->save();
        Notification::make()->title('Pas un engagement : '.$record->name)->success()->send();
    }

    protected function getViewData(): array
    {
        $plan = CommitmentPlanner::current();

        return [
            'plan' => $plan,
            'items' => $plan->sorted(),
            'weeks' => $plan->weeks(6),
            'daily' => Capacity::dailyMinutes(),
            'settingsUrl' => TaskSettings::getUrl(),
            'record' => Track::record(),
            'estimates' => Track::estimates(),
            'factor' => Track::factor(),
            'toQualify' => Task::query()->open()->where('to_qualify', true)->with('client')
                ->orderBy('due_on')->orderBy('id')->get(),
        ];
    }
}
