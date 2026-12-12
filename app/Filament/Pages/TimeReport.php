<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Clients\ClientResource;
use App\Services\Time\TimeStats;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Temps › Totaux : semaine, mois ou année (choix retenu, « time.unit »), navigation dans le temps ; touch time, part
 * facturable, par client et par jour / semaine / mois, ratio TT / LD des tâches clôturées.
 */
class TimeReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Totaux';

    protected static ?string $title = 'Temps';

    protected static ?string $slug = 'temps';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.time-report';

    public const UNITS = ['semaine' => 'Semaine', 'mois' => 'Mois', 'annee' => 'Année'];

    #[Url(as: 'par')]
    public ?string $unit = null;

    /** Un jour de la période affichée (AAAA-MM-JJ), vide = aujourd'hui. */
    #[Url(as: 'le')]
    public ?string $day = null;

    public function mount(): void
    {
        $user = auth()->user();
        if (! array_key_exists((string) $this->unit, self::UNITS)) {
            $this->unit = (string) $user?->preference('time.unit', 'semaine');
            $this->unit = array_key_exists($this->unit, self::UNITS) ? $this->unit : 'semaine';
        }
        $user?->rememberPreference('time.unit', $this->unit);
    }

    public function updatedUnit(): void
    {
        $this->unit = array_key_exists((string) $this->unit, self::UNITS) ? $this->unit : 'semaine';
        $this->day = null;
        auth()->user()?->rememberPreference('time.unit', $this->unit);
    }

    public function shift(int $steps): void
    {
        $day = $this->current();
        $day = match ($this->unit) {
            'annee' => $day->addYears($steps),
            'mois' => $day->startOfMonth()->addMonths($steps),
            default => $day->addWeeks($steps),
        };
        $this->day = TimeStats::period($this->unit, $day)[0]->equalTo(TimeStats::period($this->unit, CarbonImmutable::today())[0]) ? null : $day->toDateString();
    }

    public function current(): CarbonImmutable
    {
        try {
            return $this->day ? CarbonImmutable::parse($this->day) : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    public function getSubheading(): string|Htmlable|null
    {
        [$from, $to] = TimeStats::period($this->unit, $this->current());

        return match ($this->unit) {
            'annee' => 'Année '.$from->year,
            'mois' => ucfirst($from->translatedFormat('F Y')),
            default => 'Semaine du '.$from->translatedFormat('j F').' au '.$to->subDay()->translatedFormat('j F Y'),
        };
    }

    protected function getViewData(): array
    {
        [$from, $to] = TimeStats::period($this->unit, $this->current());
        $stats = new TimeStats($from, $to);

        return [
            'totals' => $stats->totals(),
            'clients' => $stats->byClient(),
            'series' => $stats->series($this->unit),
            'flow' => $stats->flow(),
            'isCurrent' => $this->day === null,
            'clientUrl' => fn ($client) => $client ? ClientResource::getUrl('view', ['record' => $client]) : null,
        ];
    }
}
