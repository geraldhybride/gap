<?php

namespace App\Filament\Support;

use App\Enums\TaskOptionField;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Models\TaskOption;
use App\Services\Calendar\CalendarSettings;
use App\Support\Duration;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Champs d'une tâche (repris de Notion), communs à la fiche et à la saisie rapide. full = tous les champs ; sinon
 * l'essentiel (nom, client, échéance, suivi). Créneau dans Google Agenda (0.4.0) : proposé quand l'agenda est connecté ;
 * il demande une échéance avec heure.
 */
final class TaskForm
{
    public static function components(bool $full = true): array
    {
        $essentials = [
            TextInput::make('name')->label('Nom')->required()->maxLength(500)->autofocus()->columnSpanFull(),
            self::clientSelect(),
            Select::make('track')->label('Suivi')->options(TaskTrack::class)->default(TaskTrack::Inbox)->required()->native(false),
            DatePicker::make('due_on')->label('Échéance')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()
                ->required(fn (Get $get) => (bool) $get('calendar_wanted')),
            TimePicker::make('due_time')->label('Heure de l\'échéance')->seconds(false)->native(true)
                ->required(fn (Get $get) => (bool) $get('calendar_wanted')),
            Toggle::make('calendar_wanted')->label('Créneau dans Google Agenda')->live()
                ->helperText('À l\'heure de l\'échéance ; déplacé dans Google, il déplace la tâche.')
                ->visible(fn () => CalendarSettings::connected()),
            TextInput::make('calendar_minutes')->label('Durée du créneau (minutes)')->numeric()->integer()->minValue(5)->maxValue(1440)
                ->placeholder('60')
                ->visible(fn (Get $get) => CalendarSettings::connected() && $get('calendar_wanted')),
        ];

        if (! $full) {
            return [Grid::make(2)->schema($essentials)];
        }

        return [
            Grid::make(2)->schema([
                ...$essentials,
                Select::make('state')->label('État')->options(TaskState::class)->default(TaskState::NotStarted)->required()->native(false),
                Select::make('when_id')->label('Quand')->options(fn () => TaskOption::choices(TaskOptionField::When))->native(false),
                TextInput::make('planned_minutes')->label('Temps prévu')->placeholder('ex. 1h30, 45 min')
                    ->formatStateUsing(fn ($state) => $state ? Duration::format((int) $state) : null)
                    ->dehydrateStateUsing(fn ($state) => Duration::parse($state))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (filled($value) && Duration::parse((string) $value) === null) {
                            $fail('Durée illisible : écrivez par exemple 1h30, 45 min ou 2h.');
                        }
                    }),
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
