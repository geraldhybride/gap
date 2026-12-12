<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Listes de valeurs modifiables dans les réglages (table task_options). */
enum TaskOptionField: string implements HasLabel
{
    case Type = 'type';
    case Action = 'action';
    case Channel = 'channel';
    case When = 'when';

    public function getLabel(): string
    {
        return match ($this) {
            self::Type => 'Type',
            self::Action => 'Action',
            self::Channel => 'Canal',
            self::When => 'Quand',
        };
    }

    /** Valeurs de départ (base Notion « Tâches », 10/12/2026). */
    public function defaults(): array
    {
        return match ($this) {
            self::Type => ['CDO', 'CDP', 'Commercial', 'Emarketing', 'Formation', 'Infra', 'Juridique', 'Technique', 'Support'],
            self::Action => ['Devis', 'Gestion', 'Planning', 'Prod', 'RDV'],
            self::Channel => ['Email', 'Téléphone', 'Réunion', 'Visio'],
            self::When => ['Avant 10h', 'Matin', 'Midi', 'Après-midi', 'Après 17h'],
        };
    }

    /** Colonne de la tâche. */
    public function column(): string
    {
        return $this->value.'_id';
    }
}
