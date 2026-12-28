<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\TaskStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Tâches : voir App\Services\Stats\TaskStats. */
class StatsTasks extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Tâches';

    protected static ?string $slug = 'statistiques/taches';

    protected static ?int $navigationSort = 1;

    public static function report(): string
    {
        return TaskStats::class;
    }
}
