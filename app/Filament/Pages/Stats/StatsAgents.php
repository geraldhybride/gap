<?php

namespace App\Filament\Pages\Stats;

use App\Services\Stats\AgentStats;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Statistiques › Agents et Claude : voir App\Services\Stats\AgentStats. */
class StatsAgents extends StatsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'Agents et Claude';

    protected static ?string $slug = 'statistiques/agents';

    protected static ?int $navigationSort = 8;

    /** Onglet masqué tant qu'il n'y a ni lancement, ni compte rendu, ni écriture de Claude. */
    public static function getNavigationItems(): array
    {
        return AgentStats::hasData() ? parent::getNavigationItems() : [];
    }

    public static function report(): string
    {
        return AgentStats::class;
    }
}
