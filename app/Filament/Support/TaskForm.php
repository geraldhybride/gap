<?php

namespace App\Filament\Support;

use App\Enums\TaskOptionField;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Models\TaskOption;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Grid;

/**
 * Champs d'une tâche (repris de Notion), communs à la fiche et à la saisie rapide. full = tous les champs ; sinon
 * l'essentiel (nom, client, échéance, suivi).
 */
final class TaskForm
{
    public static function components(bool $full = true): array
    {
        $essentials = [
            TextInput::make('name')->label('Nom')->required()->maxLength(500)->autofocus()->columnSpanFull(),
            self::clientSelect(),
            Select::make('track')->label('Suivi')->options(TaskTrack::class)->default(TaskTrack::Inbox)->required()->native(false),
            DatePicker::make('due_on')->label('Échéance')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection(),
            TimePicker::make('due_time')->label('Heure de l\'échéance')->seconds(false)->native(true),
        ];

        if (! $full) {
            return [Grid::make(2)->schema($essentials)];
        }

        return [
            Grid::make(2)->schema([
                ...$essentials,
                Select::make('state')->label('État')->options(TaskState::class)->default(TaskState::NotStarted)->required()->native(false),
                Select::make('when_id')->label('Quand')->options(fn () => TaskOption::choices(TaskOptionField::When))->native(false),
                TimePicker::make('planned_time')->label('H prévue')->seconds(false)->native(true),
                Select::make('type_id')->label('Type')->options(fn () => TaskOption::choices(TaskOptionField::Type))->native(false),
                Select::make('action_id')->label('Action')->options(fn () => TaskOption::choices(TaskOptionField::Action))->native(false),
                Select::make('channel_id')->label('Canal')->options(fn () => TaskOption::choices(TaskOptionField::Channel))->native(false),
                Textarea::make('summary')->label('Résumé')->rows(5)->columnSpanFull(),
            ]),
        ];
    }

    public static function clientSelect(): Select
    {
        return Select::make('client_id')
            ->label('Client')
            ->options(fn () => Client::query()->ordered()->pluck('name', 'id')->all())
            ->searchable()
            ->preload()
            ->native(false);
    }
}
