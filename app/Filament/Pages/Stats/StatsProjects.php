<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\ProjectStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Projets et objectifs : voir App\Services\Stats\ProjectStats. */
class StatsProjects extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?string $navigationLabel = 'Projets et objectifs';

    protected static ?string $slug = 'statistiques/projets';

    protected static ?int $navigationSort = 4;

    public static function report(): string
    {
        return ProjectStats::class;
    }
}
