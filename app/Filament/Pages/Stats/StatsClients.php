<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\ClientStats;
use App\Services\Stats\Report;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Statistiques › Clients : voir App\Services\Stats\ClientStats. */
class StatsClients extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Clients';

    protected static ?string $slug = 'statistiques/clients';

    protected static ?int $navigationSort = 5;

    /** Colonne de tri du tableau (clé de ClientStats::SORTS). */
    #[Url(as: 'tri')]
    public string $sort = 'minutes';

    protected function prepare(Report $report): void
    {
        $report->sort = array_key_exists($this->sort, ClientStats::SORTS) ? $this->sort : 'minutes';
    }

    public static function report(): string
    {
        return ClientStats::class;
    }
}
