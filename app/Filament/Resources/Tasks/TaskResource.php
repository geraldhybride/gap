<?php

namespace App\Filament\Resources\Tasks;

use App\Enums\TaskOptionField;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Resources\Tasks\Pages\ManageTasks;
use App\Filament\Support\TaskForm;
use App\Filament\Support\TimeActions;
use App\Models\Objective;
use App\Models\Task;
use App\Models\TaskOption;
use App\Support\Duration;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tâches, vue Liste : regroupées par Suivi et triées par échéance (comme la « Liste générale » de Notion), filtres
 * par client, État, Type et échéance. Les autres vues (kanban, semaine, terminées) sont des pages de la rubrique.
 */
class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $navigationLabel = 'Liste';

    protected static ?string $modelLabel = 'tâche';

    protected static ?string $pluralModelLabel = 'tâches';

    protected static ?string $slug = 'taches/liste';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components(TaskForm::components());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'project.objective', 'objective', 'type', 'action', 'channel', 'when'])->withSum('timeEntries', 'minutes'))
            ->columns([
                TextColumn::make('name')->label('Tâche')->searchable()->wrap()->weight('medium')
                    ->description(fn (Task $record) => $record->summary ? str($record->summary)->limit(90) : null),
                TextColumn::make('client.name')->label('Client')->searchable()->sortable()->placeholder('—'),
                TextColumn::make('project.name')->label('Projet')->searchable()->wrap()->placeholder('—')->toggleable(),
                TextColumn::make('effective_objective')->label('Objectif')->wrap()->placeholder('—')->toggleable()
                    ->state(fn (Task $record) => $record->effectiveObjective()?->name),
                TextColumn::make('state')->label('État')->badge()->sortable(),
                TextColumn::make('due_on')->label('Échéance')->sortable()
                    ->formatStateUsing(fn (Task $record) => $record->dueLabel())
                    ->color(fn (Task $record) => $record->isLate() ? 'danger' : null)
                    ->weight(fn (Task $record) => $record->isLate() ? 'bold' : null)
                    ->placeholder('—'),
                TextColumn::make('when.label')->label('Quand')->placeholder('—')->toggleable(),
                TextColumn::make('type.label')->label('Type')->badge()->color('gray')->placeholder('—')->toggleable(),
                TextColumn::make('action.label')->label('Action')->placeholder('—')->toggleable(),
                TextColumn::make('channel.label')->label('Canal')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('time_entries_sum_minutes')->label('TT')->tooltip('Touch time : temps saisi sur la tâche')
                    ->formatStateUsing(fn ($state) => Duration::format((int) $state))->placeholder('—')->alignEnd()->toggleable(),
                TextColumn::make('lead')->label('LD')->tooltip('Lead time : de la création à la clôture (à maintenant si ouverte)')
                    ->state(fn (Task $record) => Duration::long($record->leadMinutes()))->color('gray')->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([
                Group::make('track')->label('Suivi')->collapsible()
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw(TaskTrack::orderSql('tasks.track').' '.$direction)),
                Group::make('client.name')->label('Client')->collapsible(),
                Group::make('project.name')->label('Projet')->collapsible(),
                Group::make('effective_objective')->label('Objectif')->collapsible()
                    ->getKeyFromRecordUsing(fn (Task $record) => (string) ($record->effectiveObjective()?->id ?? 0))
                    ->getTitleFromRecordUsing(fn (Task $record) => $record->effectiveObjective()?->name ?? 'Sans objectif')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query
                        ->orderByRaw(Task::OBJECTIVE_SQL.' IS NULL')
                        ->orderByRaw('(SELECT objectives.name FROM objectives WHERE objectives.id = '.Task::OBJECTIVE_SQL.') '.($direction === 'desc' ? 'desc' : 'asc'))
                        ->orderByRaw(Task::OBJECTIVE_SQL))
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key) => $query->whereRaw('COALESCE('.Task::OBJECTIVE_SQL.', 0) = ?', [(int) $key])),
                Group::make('state')->label('État')->collapsible(),
            ])
            ->defaultGroup('track')
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('tasks.due_on IS NULL')->orderBy('tasks.due_on')->orderBy('tasks.due_time')->orderBy('tasks.id'))
            ->filters([
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable()->preload()->multiple(),
                SelectFilter::make('project_id')->label('Projet')->relationship('project', 'name')->searchable()->preload()->multiple(),
                SelectFilter::make('objective')->label('Objectif')->multiple()->searchable()
                    ->options(fn () => Objective::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['values'] ?? [], fn (Builder $q, array $ids) => $q
                        ->where(function (Builder $any) use ($ids) {
                            foreach ($ids as $id) {
                                $any->orWhere(fn (Builder $one) => $one->forObjective((int) $id));
                            }
                        }))),
                SelectFilter::make('state')->label('État')->options(TaskState::class)->multiple()
                    ->default(array_map(fn (TaskState $s) => $s->value, TaskState::open())),
                SelectFilter::make('track')->label('Suivi')->options(TaskTrack::class)->multiple(),
                SelectFilter::make('type_id')->label('Type')->options(fn () => TaskOption::choices(TaskOptionField::Type))->multiple(),
                SelectFilter::make('due')->label('Échéance')
                    ->options(['todo' => 'Aujourd\'hui et en retard', 'late' => 'En retard', 'today' => 'Aujourd\'hui', 'next' => '7 prochains jours', 'week' => 'Cette semaine', 'none' => 'Sans échéance'])
                    ->query(fn (Builder $query, array $data) => self::dueScope($query, $data['value'] ?? null)),
                Filter::make('waiting')->label('En attente (état ou suivi)')->toggle()->query(fn (Builder $query) => $query->waiting()),
            ])
            ->persistFiltersInSession()
            ->persistSearchInSession()
            ->persistSortInSession()
            ->recordAction('edit')
            ->recordActions([
                TimeActions::startAction()->label('')->iconButton()->tooltip('Démarrer le chrono')
                    ->visible(fn (Task $record) => $record->state->isOpen()),
                Action::make('finish')->label('Terminer')->icon(Heroicon::OutlinedCheck)->color('success')->iconButton()
                    ->tooltip('Marquer terminée')
                    ->visible(fn (Task $record) => $record->state->isOpen())
                    ->action(fn (Task $record) => $record->update(['state' => TaskState::Done])),
                ActionGroup::make([
                    EditAction::make()->label('Modifier')->modalWidth('3xl'),
                    TimeActions::logAction(),
                    Action::make('notion')->label('Page Notion')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(fn (Task $record) => $record->notion_url, shouldOpenInNewTab: true)
                        ->visible(fn (Task $record) => filled($record->notion_url)),
                    DeleteAction::make()->label('Supprimer'),
                ])->icon(Heroicon::OutlinedEllipsisVertical),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('changeTrack')->label('Changer le suivi')->icon(Heroicon::OutlinedArrowsRightLeft)
                        ->schema([Select::make('track')->label('Suivi')->options(TaskTrack::class)->required()])
                        ->action(fn (Collection $records, array $data) => $records->each->update(['track' => $data['track']]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('changeState')->label('Changer l\'état')->icon(Heroicon::OutlinedFlag)
                        ->schema([Select::make('state')->label('État')->options(TaskState::class)->required()])
                        ->action(fn (Collection $records, array $data) => $records->each->update(['state' => $data['state']]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label('Supprimer'),
                ]),
            ])
            ->emptyStateHeading('Aucune tâche')
            ->emptyStateDescription('Touche N, ou « Nouvelle tâche », pour en ajouter une.');
    }

    public static function dueScope(Builder $query, ?string $due): Builder
    {
        $today = CarbonImmutable::today();

        return match ($due) {
            'late' => $query->whereDate('due_on', '<', $today),
            'today' => $query->whereDate('due_on', $today),
            'todo' => $query->whereDate('due_on', '<=', $today),
            'next' => $query->whereDate('due_on', '>', $today)->whereDate('due_on', '<=', $today->addDays(7)),
            'week' => $query->whereDate('due_on', '>=', $today->startOfWeek())->whereDate('due_on', '<=', $today->endOfWeek()),
            'none' => $query->whereNull('due_on'),
            default => $query,
        };
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'client.name'];
    }

    public static function getGlobalSearchResultDetails($record): array
    {
        return array_filter(['Client' => $record->client?->name, 'État' => $record->state->getLabel(), 'Échéance' => $record->dueLabel()]);
    }

    /** Recherche générale (Ctrl+K) : ouvre la fiche de la tâche par-dessus la liste. */
    public static function getGlobalSearchResultUrl($record): string
    {
        return static::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $record->getKey()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTasks::route('/'),
        ];
    }
}
