<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\CommitmentStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Engagements : voir App\Services\Stats\CommitmentStats. */
class StatsCommitments extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $navigationLabel = 'Engagements';

    protected static ?string $slug = 'statistiques/engagements';

    protected static ?int $navigationSort = 3;

    public static function report(): string
    {
        return CommitmentStats::class;
    }
}
