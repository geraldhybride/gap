<?php

namespace App\Filament\Pages;

use App\Services\Commitments\Capacity;
use App\Services\Commitments\Track;
use App\Support\Duration;
use App\Support\WeekDays;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Réglages › Tâches (0.8.3) : jours de la vue Semaine (lundi à vendredi, samedi et dimanche ajoutés au choix).
 * 0.12.0 : capacité des engagements (heures par jour, part de production client, marge pour l'imprévu). Les jours
 * ouvrés des engagements sont ceux de la vue Semaine.
 */
class TaskSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Tâches';

    protected static ?string $title = 'Réglages des tâches';

    protected static ?string $slug = 'reglages/taches';

    protected static ?int $navigationSort = 71;

    protected string $view = 'filament.pages.task-settings';

    public float|string $hoursPerDay = 8;

    public int|string $productionShare = 30;

    public int|string $margin = 30;

    public function mount(): void
    {
        $s = Capacity::settings();
        $this->hoursPerDay = $s['hours_per_day'];
        $this->productionShare = $s['production_share'];
        $this->margin = $s['margin'];
    }

    public function saveCapacity(): void
    {
        $this->validate([
            'hoursPerDay' => ['required', 'numeric', 'min:1', 'max:14'],
            'productionShare' => ['required', 'integer', 'min:5', 'max:100'],
            'margin' => ['required', 'integer', 'min:0', 'max:80'],
        ], [], ['hoursPerDay' => 'heures par jour', 'productionShare' => 'part de production client', 'margin' => 'marge']);

        Capacity::save((float) $this->hoursPerDay, (int) $this->productionShare, (int) $this->margin);
        Notification::make()->success()->title('Capacité enregistrée : '.Duration::format(Capacity::dailyMinutes(), '0 min').' de production par jour ouvré')->send();
    }

    /** Correction des estimations (0.12.1) : le rapport temps réel / temps prévu corrige le reste à faire. */
    public function toggleCalibration(): void
    {
        $on = ! Track::calibrationEnabled();
        Track::setCalibration($on);
        Notification::make()->success()->title($on ? 'Correction des estimations activée' : 'Correction des estimations coupée')->send();
    }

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
            'daily' => Duration::format(Capacity::dailyMinutes(), '0 min'),
            'calibrate' => Track::calibrationEnabled(),
            'estimates' => Track::estimates(),
            'factor' => Track::factor(),
            'minTasks' => Track::MIN_TASKS,
            'days' => collect(WeekDays::WEEKEND)->map(fn (array $d, string $key) => ['label' => $d[0], 'on' => in_array($key, $weekend, true)])->all(),
        ];
    }
}
