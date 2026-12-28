<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\OverviewStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Vue d'ensemble : voir App\Services\Stats\OverviewStats. */
class StatsOverview extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Vue d\'ensemble';

    protected static ?string $slug = 'statistiques';

    protected static ?int $navigationSort = 0;

    public static function report(): string
    {
        return OverviewStats::class;
    }
}
