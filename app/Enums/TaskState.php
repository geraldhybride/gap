<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** État d'une tâche (repris de Notion, liste fixe). Terminé pose la date de clôture (lead time). */
enum TaskState: string implements HasColor, HasLabel
{
    case Urgent = 'urgent';
    case NotStarted = 'not_started';
    case Waiting = 'waiting';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return match ($this) {
            self::Urgent => 'Urgent',
            self::NotStarted => 'Pas commencé',
            self::Waiting => 'En attente',
            self::InProgress => 'En cours',
            self::Done => 'Terminé',
            self::Archived => 'Archivé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Urgent => 'danger',
            self::NotStarted => 'gray',
            self::Waiting => 'warning',
            self::InProgress => 'info',
            self::Done => 'success',
            self::Archived => 'gray',
        };
    }

    /** États d'une tâche encore à faire. */
    public static function open(): array
    {
        return [self::Urgent, self::NotStarted, self::Waiting, self::InProgress];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
