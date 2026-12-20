<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Statut d'une demande de fonctionnalité pour GAP (0.8.11) : Demande → Acceptée → En cours → Livrée, ou Refusée. */
enum RequestStatus: string implements HasColor, HasIcon, HasLabel
{
    case Requested = 'requested';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Delivered = 'delivered';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Requested => 'Demande',
            self::Accepted => 'Acceptée',
            self::InProgress => 'En cours',
            self::Delivered => 'Livrée',
            self::Rejected => 'Refusée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requested => 'gray',
            self::Accepted => 'info',
            self::InProgress => 'warning',
            self::Delivered => 'success',
            self::Rejected => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Requested => Heroicon::OutlinedLightBulb,
            self::Accepted => Heroicon::OutlinedHandThumbUp,
            self::InProgress => Heroicon::OutlinedWrenchScrewdriver,
            self::Delivered => Heroicon::OutlinedCheckBadge,
            self::Rejected => Heroicon::OutlinedXCircle,
        };
    }

    /** Statuts d'une demande encore à traiter ou à livrer. */
    public static function open(): array
    {
        return [self::Requested, self::Accepted, self::InProgress];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
