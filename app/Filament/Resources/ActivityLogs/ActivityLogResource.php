<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Agents › Journal (0.5.0) : écritures faites dans GAP par le connecteur Claude (Claude ou un agent nommé), en lecture
 * seule. Écrit par App\Mcp\Tools\GapTool::record().
 */
class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Journal';

    protected static ?string $modelLabel = 'écriture';

    protected static ?string $pluralModelLabel = 'journal';

    protected static ?string $slug = 'agents/journal';

    protected static ?int $navigationSort = 51;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('Le')->dateTime('d/m/Y à H:i:s'),
            TextEntry::make('agent')->label('Agent'),
            TextEntry::make('action')->label('Action')->formatStateUsing(fn (string $state) => ActivityLog::ACTIONS[$state] ?? $state),
            TextEntry::make('summary')->label('Détail')->columnSpanFull(),
            KeyValueEntry::make('details')->label('Paramètres')->keyLabel('Paramètre')->valueLabel('Valeur')->columnSpanFull()
                ->state(fn (ActivityLog $record) => collect($record->details ?? [])->map(fn ($v) => is_scalar($v) || $v === null ? (is_bool($v) ? ($v ? 'oui' : 'non') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE))->all()),
            TextEntry::make('oauth_client')->label('Connexion Claude')->placeholder('—'),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('agent')->label('Agent')->badge()->color('gray')->searchable(),
                TextColumn::make('action')->label('Action')->formatStateUsing(fn (string $state) => ActivityLog::ACTIONS[$state] ?? $state),
                TextColumn::make('summary')->label('Détail')->wrap()->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('action')->label('Action')->options(ActivityLog::ACTIONS),
                SelectFilter::make('agent')->label('Agent')
                    ->options(fn () => ActivityLog::query()->distinct()->orderBy('agent')->pluck('agent', 'agent')->all()),
            ])
            ->recordActions([ViewAction::make()->label('Voir')->modalHeading('Écriture du connecteur Claude')])
            ->emptyStateHeading('Aucune écriture')
            ->emptyStateDescription('Les créations et modifications faites par Claude ou un agent s\'inscrivent ici.');
    }

    public static function getPages(): array
    {
        return ['index' => ListActivityLogs::route('/')];
    }
}
