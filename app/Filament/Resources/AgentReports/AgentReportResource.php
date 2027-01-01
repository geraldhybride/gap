<?php

namespace App\Filament\Resources\AgentReports;

use App\Filament\Resources\AgentReports\Pages\ManageAgentReports;
use App\Models\AgentReport;
use App\Support\SafeMarkdown;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Agents › Comptes rendus (0.5.0) : textes déposés par les agents (tâches planifiées de claude.ai) ou par Claude,
 * avec l'outil « deposer_compte_rendu » du connecteur. Markdown affiché nettoyé (Filament : Str::sanitizeHtml).
 * Ouvrir un compte rendu le marque lu. Depuis la 0.6.0, rattaché à l'agent du registre et au lancement (agent_id, agent_run_id).
 */
class AgentReportResource extends Resource
{
    protected static ?string $model = AgentReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Comptes rendus';

    protected static ?string $modelLabel = 'compte rendu';

    protected static ?string $pluralModelLabel = 'comptes rendus';

    protected static ?string $slug = 'agents/comptes-rendus';

    protected static ?int $navigationSort = 50;

    public static function getNavigationBadge(): ?string
    {
        $unread = AgentReport::query()->whereNull('read_at')->count();

        return $unread ? (string) $unread : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)->schema([
                TextEntry::make('agent')->label('Agent'),
                TextEntry::make('created_at')->label('Déposé le')->dateTime('d/m/Y à H:i'),
                TextEntry::make('client.name')->label('Client')->placeholder('—'),
            ]),
            TextEntry::make('run.created_at')->label('Lancement par GAP')->dateTime('d/m/Y à H:i')
                ->prefix(fn (AgentReport $record) => 'n° '.$record->agent_run_id.' du ')->visible(fn (AgentReport $record) => $record->agent_run_id !== null),
            TextEntry::make('task.name')->label('Tâche')->placeholder('—'),
            TextEntry::make('body')->label('Compte rendu')->prose()->formatStateUsing(fn (string $state) => SafeMarkdown::html($state))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'task']))
            ->columns([
                TextColumn::make('title')->label('Titre')->weight(fn (AgentReport $r) => $r->read_at ? 'normal' : 'bold')->searchable()->wrap(),
                TextColumn::make('agent')->label('Agent')->badge()->color('gray')->searchable(),
                TextColumn::make('client.name')->label('Client')->placeholder('—'),
                TextColumn::make('created_at')->label('Déposé le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('agent')->label('Agent')
                    ->options(fn () => AgentReport::query()->distinct()->orderBy('agent')->pluck('agent', 'agent')->all()),
                SelectFilter::make('agent_run_id')->label('Lancement')
                    ->options(fn () => AgentReport::query()->whereNotNull('agent_run_id')->distinct()->pluck('agent_run_id')->mapWithKeys(fn ($id) => [$id => 'n° '.$id])->all()),
                TernaryFilter::make('unread')->label('Non lus')
                    ->queries(true: fn (Builder $query) => $query->whereNull('read_at'), false: fn (Builder $query) => $query->whereNotNull('read_at')),
            ])
            ->recordActions([
                ViewAction::make()->label('Lire')->modalWidth('4xl')
                    ->modalHeading(fn (AgentReport $record) => $record->title)
                    ->mutateRecordDataUsing(function (array $data, AgentReport $record): array {
                        $record->read_at ?? $record->forceFill(['read_at' => now()])->save();

                        return $data;
                    }),
                Action::make('unread')->label('Marquer non lu')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                    ->visible(fn (AgentReport $record) => $record->read_at !== null)
                    ->action(fn (AgentReport $record) => $record->forceFill(['read_at' => null])->save()),
                DeleteAction::make()->label('Supprimer'),
            ])
            ->recordAction('view')
            ->emptyStateHeading('Aucun compte rendu')
            ->emptyStateDescription('Les agents et Claude déposent ici leurs comptes rendus par le connecteur Claude de GAP.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAgentReports::route('/')];
    }
}
