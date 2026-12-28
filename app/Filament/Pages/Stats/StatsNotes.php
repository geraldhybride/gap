<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\NoteStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Notes : voir App\Services\Stats\NoteStats. */
class StatsNotes extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static ?string $navigationLabel = 'Notes';

    protected static ?string $slug = 'statistiques/notes';

    protected static ?int $navigationSort = 7;

    public static function report(): string
    {
        return NoteStats::class;
    }
}
