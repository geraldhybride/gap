<?php

namespace App\Filament\Resources\Clients;

use App\Filament\Resources\Clients\Pages\ManageClients;
use App\Filament\Resources\Clients\Pages\ViewClient;
use App\Models\Client;
use App\Models\HmClient;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Clients de GAP : reliés à un client de Hybride Manager (liste relue chaque nuit) ou propres à GAP ; HC et Nematis
 * sont internes. Un client relié garde son propre nom dans GAP.
 */
class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Clients';

    protected static ?string $modelLabel = 'client';

    protected static ?string $pluralModelLabel = 'clients';

    protected static ?string $slug = 'clients';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('hm_client_id')
                ->label('Client de Hybride Manager')
                ->helperText('Vide : client propre à GAP.')
                ->options(fn () => HmClient::query()->orderBy('name')->get()->mapWithKeys(fn (HmClient $c) => [$c->id => $c->choiceLabel()])->all())
                ->searchable()
                ->unique(ignoreRecord: true)
                ->live()
                ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                    if ($state && blank($get('name'))) {
                        $set('name', HmClient::find($state)?->name);
                    }
                })
                ->columnSpanFull(),
            TextInput::make('name')->label('Nom')->required()->maxLength(255),
            Toggle::make('is_internal')->label('Client interne')->inline(false),
            Textarea::make('notes')->label('Notes')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('hmClient')->withCount('openTasks'))
            ->columns([
                TextColumn::make('name')->label('Client')->searchable()->sortable()->weight('medium'),
                IconColumn::make('is_internal')->label('Interne')->boolean()->trueIcon(Heroicon::OutlinedHome)->falseIcon(null)->alignCenter(),
                TextColumn::make('hmClient.name')->label('Dans Hybride Manager')->placeholder('—')
                    ->url(fn (Client $record) => $record->hmUrl(), shouldOpenInNewTab: true)
                    ->color(fn (Client $record) => $record->hmClient?->missing_since ? 'danger' : 'primary')
                    ->tooltip(fn (Client $record) => $record->hmClient?->missing_since ? 'Absent de Hybride Manager depuis le '.$record->hmClient->missing_since->format('d/m/Y') : null),
                TextColumn::make('open_tasks_count')->label('Tâches ouvertes')->sortable()->alignCenter()
                    ->color(fn (Client $record) => $record->open_tasks_count ? 'primary' : 'gray'),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('is_internal')->orderBy('name'))
            ->filters([
                TernaryFilter::make('is_internal')->label('Interne'),
                TernaryFilter::make('linked')->label('Relié à Hybride Manager')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('hm_client_id'), false: fn (Builder $query) => $query->whereNull('hm_client_id')),
                TernaryFilter::make('with_tasks')->label('Tâches ouvertes')
                    ->queries(true: fn (Builder $query) => $query->has('openTasks'), false: fn (Builder $query) => $query->doesntHave('openTasks')),
            ])
            ->recordUrl(fn (Client $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Fiche'),
                    EditAction::make()->label('Modifier'),
                    DeleteAction::make()->label('Supprimer')
                        ->modalDescription('Les tâches du client sont gardées, sans client. Ses projets (avec leurs documents) et ses notes sont supprimés.'),
                ])->icon(Heroicon::OutlinedEllipsisVertical),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageClients::route('/'),
            'view' => ViewClient::route('/{record}'),
        ];
    }
}
