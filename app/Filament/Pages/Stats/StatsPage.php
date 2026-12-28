<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\Period;
use App\Services\Stats\Report;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Base des onglets de la rubrique Statistiques (0.17.0) : un onglet = une page + un rapport (App\Services\Stats).
 * Période commune : l'unité est retenue pour le compte (« stats.unit »), le jour affiché pour la session
 * (« stats.day »), donc changer d'onglet garde la période.
 */
abstract class StatsPage extends Page
{
    protected static ?string $title = 'Statistiques';

    protected string $view = 'filament.pages.stats';

    #[Url(as: 'par')]
    public ?string $unit = null;

    /** Un jour de la période affichée (AAAA-MM-JJ), vide = aujourd'hui. */
    #[Url(as: 'le')]
    public ?string $day = null;

    /** @return class-string<Report> */
    abstract public static function report(): string;

    public function mount(): void
    {
        if (! array_key_exists((string) $this->unit, Period::UNITS)) {
            $this->unit = Period::make(auth()->user()?->preference('stats.unit'))->unit;
        }
        $this->day ??= session('stats.day');
        $this->remember();
    }

    public function updatedUnit(): void
    {
        $this->unit = Period::make($this->unit)->unit;
        $this->remember();
    }

    public function shift(int $steps): void
    {
        $this->show($this->period()->shifted($steps));
    }

    public function today(): void
    {
        $this->show(Period::make($this->unit));
    }

    private function show(Period $period): void
    {
        $this->day = $period->isCurrent() ? null : $period->from->toDateString();
        $this->remember();
    }

    private function remember(): void
    {
        auth()->user()?->rememberPreference('stats.unit', $this->unit);
        session(['stats.day' => $this->day]);
    }

    public function period(): Period
    {
        try {
            $day = $this->day ? CarbonImmutable::parse($this->day)->startOfDay() : null;
        } catch (\Throwable) {
            $day = null;
        }

        return Period::make($this->unit, $day);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->period()->label();
    }

    /** Réglages propres à un onglet (ex. tri des clients). */
    protected function prepare(Report $report): void {}

    protected function getViewData(): array
    {
        $period = $this->period();
        $report = new (static::report())($period);
        $this->prepare($report);

        return ['period' => $period, 'report' => $report, 'kpis' => $report->kpis(), 'blocks' => $report->blocks()];
    }
}
