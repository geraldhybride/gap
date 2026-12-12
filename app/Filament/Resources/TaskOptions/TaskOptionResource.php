<?php

namespace App\Filament\Resources\TaskOptions;

use App\Enums\TaskOptionField;
use App\Filament\Resources\TaskOptions\Pages\ManageTaskOptions;
use App\Models\Task;
use App\Models\TaskOption;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** Réglages › Listes de valeurs des tâches (Type, Action, Canal, Quand) : ajout, renommage, ordre, retrait. */
class TaskOptionResource extends Resource
{
    protected static ?string $model = TaskOption::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Listes de valeurs';

    protected static ?string $modelLabel = 'valeur';

    protected static ?string $pluralModelLabel = 'listes de valeurs';

    protected static ?string $slug = 'reglages/listes';

    protected static ?int $navigationSort = 70;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('field')->label('Liste')->options(TaskOptionField::class)->required()->native(false)
                ->disabledOn('edit'),
            TextInput::make('label')->label('Valeur')->required()->maxLength(100)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, $get) => $rule->where('field', $get('field'))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('Valeur')->weight('medium'),
                TextColumn::make('field')->label('Liste')->badge()->color('gray'),
                TextColumn::make('uses')->label('Tâches')->alignCenter()
                    ->state(fn (TaskOption $record) => Task::query()->where($record->field->column(), $record->id)->count()),
            ])
            ->defaultGroup('field')
            ->reorderable('sort')
            ->defaultSort('sort')
            ->filters([
                SelectFilter::make('field')->label('Liste')->options(TaskOptionField::class),
            ])
            ->recordActions([
                EditAction::make()->label('Renommer'),
                DeleteAction::make()->label('Retirer')
                    ->modalDescription(fn (TaskOption $record) => 'Les tâches qui ont cette valeur la perdent (champ vidé).'),
            ])
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaskOptions::route('/')];
    }
}
