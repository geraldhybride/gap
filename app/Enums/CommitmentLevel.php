<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Niveau de risque d'un engagement (0.12.0), calculé par App\Services\Commitments\CommitmentPlanner. */
enum CommitmentLevel: string implements HasColor, HasLabel
{
    case Overdue = 'overdue';
    case Impossible = 'impossible';
    case Tight = 'tight';
    case Ok = 'ok';

    public function getLabel(): string
    {
        return match ($this) {
            self::Overdue => 'Dépassé',
            self::Impossible => 'Intenable',
            self::Tight => 'Serré',
            self::Ok => 'Tenable',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Overdue, self::Impossible => 'danger',
            self::Tight => 'warning',
            self::Ok => 'success',
        };
    }

    /** Ordre de tri : le plus grave d'abord. */
    public function rank(): int
    {
        return match ($this) {
            self::Overdue => 0,
            self::Impossible => 1,
            self::Tight => 2,
            self::Ok => 3,
        };
    }

    public function isAlert(): bool
    {
        return $this === self::Overdue || $this === self::Impossible;
    }
}
