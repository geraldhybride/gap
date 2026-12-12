<?php

namespace App\Filament\Resources\TimeEntries;

use App\Filament\Resources\TimeEntries\Pages\ManageTimeEntries;
use App\Models\Client;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Support\Duration;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

/** Temps › Saisies : toutes les saisies (chrono et à la main), groupées par jour, avec totaux et part facturable. */
class TimeEntryResource extends Resource
{
    protected static ?string $model = TimeEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Saisies';

    protected static ?string $modelLabel = 'saisie';

    protected static ?string $pluralModelLabel = 'saisies de temps';

    protected static ?string $slug = 'temps/saisies';

    protected static ?int $navigationSort = 2;

    public const PERIODS = ['week' => 'Cette semaine', 'last_week' => 'Semaine dernière', 'month' => 'Ce mois-ci',
        'last_month' => 'Mois dernier', 'year' => 'Cette année'];

    /** Modification d'une saisie : début, durée (recalcule la fin d'un chrono), facturable, note. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('task_id')->label('Tâche')->searchable()->live()
                ->getSearchResultsUsing(fn (string $search) => Task::query()->with('client')->where('name', 'like', "%{$search}%")
                    ->orderByDesc('updated_at')->limit(30)->get()->mapWithKeys(fn (Task $t) => [$t->id => $t->name.($t->client ? ' · '.$t->client->name : '')])->all())
                ->getOptionLabelUsing(fn ($value) => Task::find($value)?->name)
                ->columnSpanFull(),
            Select::make('client_id')->label('Client')->options(fn () => Client::query()->ordered()->pluck('name', 'id')->all())
                ->searchable()->visible(fn (Get $get) => blank($get('task_id')))->columnSpanFull(),
            DateTimePicker::make('started_at')->label('Début')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')->required(),
            TextInput::make('duration')->label('Durée')->placeholder('1h30, 45, 2:15')
                ->formatStateUsing(fn (?TimeEntry $record) => $record?->minutes ? Duration::format($record->minutes, '') : null)
                ->required(fn (?TimeEntry $record) => ! $record?->isRunning())
                ->rule(fn () => function (string $attribute, $value, $fail) {
                    if (filled($value) && ! Duration::parse($value)) {
                        $fail('Durée illisible : écrire par exemple 1h30, 45 ou 2:15.');
                    }
                }),
            Toggle::make('billable')->label('Facturable')->inline(false),
            TextInput::make('note')->label('Note')->maxLength(500)->columnSpanFull(),
        ])->columns(2);
    }

    /** Applique la durée saisie : minutes, et fin d'une saisie qui a une heure de début. */
    public static function applyDuration(TimeEntry $record, array $data, ?string $duration): array
    {
        $minutes = Duration::parse($duration);
        if ($minutes && ! $record->isRunning()) {
            $data['minutes'] = $minutes;
            if ($record->ended_at || $record->source === 'chrono') {
                $data['ended_at'] = CarbonImmutable::parse($data['started_at'] ?? $record->started_at)->addMinutes($minutes);
            }
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        $sum = fn (bool $billable = false) => Summarizer::make()
            ->using(fn ($query) => (int) ($billable ? $query->where('billable', true) : $query)->sum('minutes'))
            ->formatStateUsing(fn ($state) => Duration::format((int) $state, '0 min'));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['task', 'client']))
            ->columns([
                TextColumn::make('started_at')->label('Quand')->dateTime('d/m H:i')->sortable()
                    ->description(fn (TimeEntry $record) => TimeEntry::SOURCES[$record->source] ?? null),
                TextColumn::make('task.name')->label('Tâche')->wrap()->placeholder('Sans tâche')->searchable()
                    ->description(fn (TimeEntry $record) => $record->note),
                TextColumn::make('client.name')->label('Client')->placeholder('—')->searchable()->sortable(),
                TextColumn::make('minutes')->label('Durée')->alignEnd()->sortable()
                    ->formatStateUsing(fn (?int $state) => Duration::format($state))
                    ->placeholder('en cours')
                    ->summarize([$sum()->label('Total'), $sum(true)->label('Facturable')]),
                IconColumn::make('billable')->label('Facturable')->boolean()->alignCenter(),
            ])
            ->groups([
                Group::make('started_at')->label('Jour')->collapsible()
                    ->getKeyFromRecordUsing(fn (TimeEntry $record) => $record->started_at->toDateString())
                    ->getTitleFromRecordUsing(fn (TimeEntry $record) => ucfirst($record->started_at->translatedFormat('l j F Y'))),
                Group::make('client.name')->label('Client')->collapsible(),
            ])
            ->defaultGroup('started_at')
            ->defaultSort('started_at', 'desc')
            ->filters([
                SelectFilter::make('period')->label('Période')->options(self::PERIODS)->default('week')
                    ->query(fn (Builder $query, array $data) => self::periodScope($query, $data['value'] ?? null)),
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable()->preload()->multiple(),
                TernaryFilter::make('billable')->label('Facturable'),
                Filter::make('no_task')->label('Sans tâche')->query(fn (Builder $query) => $query->whereNull('task_id'))->toggle(),
            ])
            ->persistFiltersInSession()
            ->recordAction('edit')
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->label('Modifier')->modalWidth('2xl')
                        ->mutateDataUsing(fn (array $data, TimeEntry $record) => self::applyDuration($record, Arr::except($data, 'duration'), $data['duration'] ?? null)),
                    DeleteAction::make()->label('Supprimer'),
                ])->icon(Heroicon::OutlinedEllipsisVertical),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('billable')->label('Marquer facturable')->icon(Heroicon::OutlinedCurrencyEuro)
                        ->action(fn (Collection $records) => $records->each->update(['billable' => true]))->deselectRecordsAfterCompletion(),
                    BulkAction::make('notBillable')->label('Marquer non facturable')->icon(Heroicon::OutlinedNoSymbol)
                        ->action(fn (Collection $records) => $records->each->update(['billable' => false]))->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label('Supprimer'),
                ]),
            ])
            ->emptyStateHeading('Aucune saisie sur cette période')
            ->emptyStateDescription('Démarrez le chrono depuis une tâche (▶), ou « Saisir du temps ».');
    }

    public static function periodScope(Builder $query, ?string $period): Builder
    {
        $today = CarbonImmutable::today();
        [$from, $to] = match ($period) {
            'week' => [$today->startOfWeek(), $today->startOfWeek()->addWeek()],
            'last_week' => [$today->startOfWeek()->subWeek(), $today->startOfWeek()],
            'month' => [$today->startOfMonth(), $today->startOfMonth()->addMonth()],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()],
            'year' => [$today->startOfYear(), $today->startOfYear()->addYear()],
            default => [null, null],
        };

        return $from ? $query->where('started_at', '>=', $from)->where('started_at', '<', $to) : $query;
    }

    public static function getPages(): array
    {
        return ['index' => ManageTimeEntries::route('/')];
    }
}
