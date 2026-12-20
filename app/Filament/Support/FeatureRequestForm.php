<?php

namespace App\Filament\Support;

use App\Models\FeatureRequest;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;

/** Formulaire d'une demande (0.8.11), commun à l'écran Demandes et au bouton « Idée » de la barre du haut. */
final class FeatureRequestForm
{
    public static function components(bool $full = true): array
    {
        return array_values(array_filter([
            TextInput::make('title')->label('Idée')->required()->maxLength(255)->autofocus()
                ->placeholder('En quelques mots : ce qui manque ou ce qui gêne'),
            Textarea::make('description')->label('Détails')->rows(5)->autosize()
                ->placeholder('Le besoin, un exemple, l\'écran concerné…'),
            Grid::make($full ? 3 : 2)->schema(array_values(array_filter([
                Select::make('section')->label('Rubrique')->options(FeatureRequest::sections())->default('general')
                    ->required()->native(false),
                Select::make('priority')->label('Priorité')->options(FeatureRequest::PRIORITIES)->placeholder('À fixer')
                    ->native(false),
                $full ? TextInput::make('target_version')->label('Version prévue')->maxLength(20)->placeholder('ex. 0.9.0') : null,
            ]))),
        ]));
    }
}
