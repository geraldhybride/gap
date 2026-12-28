<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\WorkTimeStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Temps : voir App\Services\Stats\WorkTimeStats. */
class StatsTime extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $navigationLabel = 'Temps';

    protected static ?string $slug = 'statistiques/temps';

    protected static ?int $navigationSort = 2;

    public static function report(): string
    {
        return WorkTimeStats::class;
    }
}
