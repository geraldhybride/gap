<?php

namespace App\Filament\Pages;

use App\Support\WeekDays;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Réglages › Tâches (0.8.3) : jours de la vue Semaine (lundi à vendredi, samedi et dimanche ajoutés au choix).
 */
class TaskSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Tâches';

    protected static ?string $title = 'Réglages des tâches';

    protected static ?string $slug = 'reglages/taches';

    protected static ?int $navigationSort = 71;

    protected string $view = 'filament.pages.task-settings';

    public function toggleWeekendDay(string $day): void
    {
        if (! array_key_exists($day, WeekDays::WEEKEND)) {
            return;
        }

        $days = WeekDays::weekend();
        $on = ! in_array($day, $days, true);
        WeekDays::setWeekend($on ? [...$days, $day] : array_diff($days, [$day]));

        Notification::make()->success()
            ->title(WeekDays::WEEKEND[$day][0].($on ? ' ajouté à la vue Semaine' : ' retiré de la vue Semaine'))->send();
    }

    protected function getViewData(): array
    {
        $weekend = WeekDays::weekend();

        return [
            'days' => collect(WeekDays::WEEKEND)->map(fn (array $d, string $key) => ['label' => $d[0], 'on' => in_array($key, $weekend, true)])->all(),
        ];
    }
}
