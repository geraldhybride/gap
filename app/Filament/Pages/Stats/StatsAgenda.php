<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\AgendaStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Agenda : voir App\Services\Stats\AgendaStats. */
class StatsAgenda extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Agenda';

    protected static ?string $slug = 'statistiques/agenda';

    protected static ?int $navigationSort = 6;

    public static function report(): string
    {
        return AgendaStats::class;
    }
}
