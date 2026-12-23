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
 * 0.12.0 : temps disponible pour les engagements (heures par jour moins temps réservé). Les jours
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

    public float|string $reservedHours = 2;

    /** Un titre de rendez-vous par ligne. */
    public string $reservedMeetings = '';

    /** Un texte par ligne, cherché dans le titre des journées entières. */
    public string $absences = '';

    public function mount(): void
    {
        $s = Capacity::settings();
        $this->hoursPerDay = $s['hours_per_day'];
        $this->reservedHours = $s['reserved_hours'];
        $this->reservedMeetings = implode("\n", $s['reserved_meetings']);
        $this->absences = implode("\n", $s['absences']);
    }

    public function saveCapacity(): void
    {
        $this->validate([
            'hoursPerDay' => ['required', 'numeric', 'min:1', 'max:14'],
            'reservedHours' => ['required', 'numeric', 'min:0', 'lt:hoursPerDay'],
            'reservedMeetings' => ['nullable', 'string', 'max:2000'],
            'absences' => ['nullable', 'string', 'max:2000'],
        ], ['reservedHours.lt' => 'Le temps réservé doit être plus court que la journée de travail.'],
            ['hoursPerDay' => 'heures par jour', 'reservedHours' => 'temps réservé', 'reservedMeetings' => 'rendez-vous compris']);

        Capacity::save((float) $this->hoursPerDay, (float) $this->reservedHours, preg_split('/\R/u', $this->reservedMeetings) ?: [],
            preg_split('/\R/u', $this->absences) ?: []);
        Notification::make()->success()->title('Temps disponible enregistré : '.Duration::format(Capacity::dailyMinutes(), '0 min').' par jour ouvré')->send();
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
