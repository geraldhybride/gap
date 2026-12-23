<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Statut d'un objectif (0.16.0), changé à la main. */
enum ObjectiveStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';
    case Active = 'active';
    case Paused = 'paused';
    case Achieved = 'achieved';
    case Dropped = 'dropped';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'À venir',
            self::Active => 'En cours',
            self::Paused => 'En pause',
            self::Achieved => 'Atteint',
            self::Dropped => 'Abandonné',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned, self::Dropped => 'gray',
            self::Active => 'info',
            self::Paused => 'warning',
            self::Achieved => 'success',
        };
    }

    /** Statuts d'un objectif encore ouvert. */
    public static function open(): array
    {
        return [self::Planned, self::Active, self::Paused];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
