<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Statut d'un projet (0.13.0), changé à la main. */
enum ProjectStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';
    case Active = 'active';
    case Paused = 'paused';
    case Done = 'done';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'À venir',
            self::Active => 'En cours',
            self::Paused => 'En pause',
            self::Done => 'Terminé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Active => 'info',
            self::Paused => 'warning',
            self::Done => 'success',
        };
    }

    /** Statuts d'un projet encore ouvert. */
    public static function open(): array
    {
        return [self::Planned, self::Active, self::Paused];
    }

    public function isOpen(): bool
    {
        return $this !== self::Done;
    }
}
