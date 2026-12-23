<?php

namespace App\Filament\Resources\Objectives;

use App\Enums\ObjectiveStatus;
use App\Filament\Resources\Objectives\Pages\ManageObjectives;
use App\Filament\Resources\Objectives\Pages\ViewObjective;
use App\Models\Objective;
use App\Support\Duration;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rubrique Objectifs (0.16.0) : les caps de Gérald, au-dessus des projets, sans client. Liste avec avancement et temps
 * passé / prévu ; la page d'un objectif est ViewObjective.
 */
class ObjectiveResource extends Resource
{
    public const DELETE_WARNING = 'Ses projets et ses tâches sont gardés, sans objectif.';

    protected static ?string $model = Objective::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?string $navigationLabel = 'Objectifs';

    protected static ?string $modelLabel = 'objectif';

    protected static ?string $pluralModelLabel = 'objectifs';

    protected static ?string $slug = 'objectifs';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nom')->placeholder('ex. Migration serveur')->required()->maxLength(255)->autofocus()->columnSpanFull(),
            TextInput::make('outcome')->label('Résultat attendu')->placeholder('ex. Tous les sites sont sur le nouveau serveur')
                ->helperText('Ce qui permettra de dire que l\'objectif est atteint.')->maxLength(500)->columnSpanFull(),
            Select::make('status')->label('Statut')->options(ObjectiveStatus::class)->default(ObjectiveStatus::Active)->required()->native(false),
            DatePicker::make('target_on')->label('Date visée')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()
                ->helperText('Repère pour vous : aucun effet sur les engagements.'),
            Textarea::make('description')->label('Description')->rows(4)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('projects'))
            ->columns([
                TextColumn::make('name')->label('Objectif')->searchable()->sortable()->weight('medium')->wrap()
                    ->description(fn (Objective $record) => $record->outcome),
                TextColumn::make('status')->label('Statut')->badge()->sortable(),
                TextColumn::make('progress')->label('Avancement')
                    ->state(fn (Objective $record) => $record->progressLabel())
                    ->placeholder('Aucune tâche')->tooltip('Tâches terminées / toutes les tâches, projets compris'),
                TextColumn::make('time')->label('Temps passé / prévu')
                    ->state(fn (Objective $record) => Duration::format($record->figures()['spent'], '0 min').' / '.Duration::format($record->figures()['planned'])),
                TextColumn::make('projects_count')->label('Projets')->alignCenter()->sortable()
                    ->color(fn (Objective $record) => $record->projects_count ? null : 'gray'),
                TextColumn::make('target_on')->label('Date visée')->date('d/m/Y')->sortable()->placeholder('—')
                    ->color(fn (Objective $record) => $record->isLate() ? 'danger' : null),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('target_on IS NULL')->orderBy('target_on')->orderBy('name'))
            ->recordUrl(fn (Objective $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Ouvrir'),
                    EditAction::make()->label('Modifier'),
                    DeleteAction::make()->label('Supprimer')->modalDescription(self::DELETE_WARNING),
                ])->icon(Heroicon::OutlinedEllipsisVertical),
            ])
            ->emptyStateHeading('Aucun objectif')
            ->emptyStateDescription('Un objectif regroupe des projets et des tâches de plusieurs clients autour d\'un même cap.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageObjectives::route('/'),
            'view' => ViewObjective::route('/{record}'),
        ];
    }
}
