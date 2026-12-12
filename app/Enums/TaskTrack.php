<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Suivi d'une tâche (repris de Notion, liste fixe), dans l'ordre de la vue Liste. */
enum TaskTrack: string implements HasColor, HasLabel
{
    case Inbox = 'inbox';
    case ToPlan = 'to_plan';
    case Waiting = 'waiting';
    case InProduction = 'in_production';

    public function getLabel(): string
    {
        return match ($this) {
            self::Inbox => 'Inbox',
            self::ToPlan => 'À planifier',
            self::Waiting => 'En attente',
            self::InProduction => 'En production',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Inbox => 'gray',
            self::ToPlan => 'info',
            self::Waiting => 'warning',
            self::InProduction => 'primary',
        };
    }

    /** Rang dans les listes (CASE SQL portable, pour grouper dans cet ordre). */
    public static function orderSql(string $column = 'track'): string
    {
        $cases = collect(self::cases())->map(fn (self $t, int $i) => "WHEN '{$t->value}' THEN {$i}")->join(' ');

        return "CASE {$column} {$cases} ELSE 99 END";
    }
}
