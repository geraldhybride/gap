<?php

namespace App\Filament\Resources\Projects;

use App\Enums\ProjectStatus;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Projects\Pages\ManageProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Support\TaskForm;
use App\Models\Client;
use App\Models\Objective;
use App\Models\Project;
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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rubrique Projets (0.13.0) : projets d'un client, créés à la main, qui regroupent des tâches et des notes. Liste avec
 * avancement (tâches terminées / toutes) et temps passé / prévu ; la page d'un projet est ViewProject.
 */
class ProjectResource extends Resource
{
    public const DELETE_WARNING = 'Ses tâches et ses notes sont gardées, sans projet. Ses liens et ses documents sont effacés.';

    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?string $navigationLabel = 'Projets';

    protected static ?string $modelLabel = 'projet';

    protected static ?string $pluralModelLabel = 'projets';

    protected static ?string $slug = 'projets';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Project $record): bool => (bool) $record?->hasLinks();

        return $schema->components([
            TextInput::make('name')->label('Nom')->required()->maxLength(255)->autofocus()->columnSpanFull(),
            Select::make('client_id')->label('Client')->required()
                ->options(fn () => Client::query()->ordered()->pluck('name', 'id')->all())
                ->searchable()->preload()->native(false)->live()
                ->disabled($locked)
                ->helperText(fn (?Project $record) => $locked($record) ? 'Non modifiable : des tâches ou des notes sont liées au projet.' : null)
                ->afterStateUpdated(fn (Set $set) => $set('hm_order_id', null)),
            Select::make('status')->label('Statut')->options(ProjectStatus::class)->default(ProjectStatus::Active)->required()->native(false)->live(),
            Text::make(fn (?Project $record) => $record?->openTasksWarning() ?? '')->color('warning')
                ->visible(fn (Get $get, ?Project $record) => self::isDone($get('status')) && $record?->status->isOpen() && $record->openTasksWarning() !== null)
                ->columnSpanFull(),
            DatePicker::make('starts_on')->label('Début')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection(),
            DatePicker::make('ends_on')->label('Fin prévue')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()
                ->afterOrEqual('starts_on')
                ->validationMessages(['after_or_equal' => 'La fin prévue doit suivre le début.'])
                ->helperText('Repère interne : les dates promises au client restent sur les tâches.'),
            Select::make('objective_id')->label('Objectif')
                ->options(fn (Get $get) => Objective::choices($get('objective_id')))
                ->searchable()->native(false)->placeholder('Aucun')
                ->helperText('Toutes les tâches du projet suivent cet objectif.')
                ->visible(fn (Get $get) => Objective::choices($get('objective_id')) !== [])
                ->dehydratedWhenHidden()
                ->columnSpanFull(),
            Select::make('hm_order_id')->label('Bon de commande')
                ->options(fn (Get $get) => TaskForm::orderChoices($get('client_id'), $get('hm_order_id')))
                ->searchable()->native(false)->placeholder('Aucun')
                ->visible(fn (Get $get) => TaskForm::orderChoices($get('client_id'), $get('hm_order_id')) !== [])
                ->dehydratedWhenHidden()
                ->columnSpanFull(),
            Textarea::make('description')->label('Description')->rows(4)->columnSpanFull(),
        ])->columns(2);
    }

    private static function isDone(mixed $status): bool
    {
        return ($status instanceof ProjectStatus ? $status : ProjectStatus::tryFrom((string) $status)) === ProjectStatus::Done;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('client')->withProgress())
            ->columns([
                TextColumn::make('name')->label('Projet')->searchable()->sortable()->weight('medium')->wrap(),
                TextColumn::make('client.name')->label('Client')->searchable()->sortable()->wrap()
                    ->url(fn (Project $record) => ClientResource::getUrl('view', ['record' => $record->client_id]))->color('primary'),
                TextColumn::make('status')->label('Statut')->badge()->sortable(),
                TextColumn::make('progress')->label('Avancement')
                    ->state(fn (Project $record) => $record->progressLabel())
                    ->placeholder('Aucune tâche')->tooltip('Tâches terminées / toutes les tâches'),
                TextColumn::make('time')->label('Temps passé / prévu')
                    ->state(fn (Project $record) => Duration::format((int) $record->time_entries_sum_minutes, '0 min')
                        .' / '.Duration::format((int) $record->tasks_sum_planned_minutes)),
                TextColumn::make('notes_count')->label('Notes')->alignCenter()->sortable()
                    ->color(fn (Project $record) => $record->notes_count ? null : 'gray'),
                TextColumn::make('ends_on')->label('Fin prévue')->date('d/m/Y')->sortable()->placeholder('—')
                    ->color(fn (Project $record) => $record->isLate() ? 'danger' : null),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('ends_on IS NULL')->orderBy('ends_on')->orderBy('name'))
            ->filters([
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable()->preload(),
                SelectFilter::make('status')->label('Statut')->options(ProjectStatus::class)->multiple(),
            ])
            ->recordUrl(fn (Project $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Ouvrir'),
                    EditAction::make()->label('Modifier'),
                    DeleteAction::make()->label('Supprimer')->modalDescription(self::DELETE_WARNING),
                ])->icon(Heroicon::OutlinedEllipsisVertical),
            ])
            ->emptyStateHeading('Aucun projet')
            ->emptyStateDescription('Un projet regroupe les tâches et les notes d\'un même chantier, pour un client.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProjects::route('/'),
            'view' => ViewProject::route('/{record}'),
        ];
    }
}
