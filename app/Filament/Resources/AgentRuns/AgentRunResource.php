<?php

namespace App\Filament\Resources\AgentRuns;

use App\Filament\Resources\AgentReports\AgentReportResource;
use App\Filament\Resources\AgentRuns\Pages\ListAgentRuns;
use App\Models\Agent;
use App\Models\AgentRun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Agents › Lancements (0.6.0) : journal des lancements faits par GAP, avec la session claude.ai et le compte rendu reçu. */
class AgentRunResource extends Resource
{
    protected static ?string $model = AgentRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    protected static ?string $navigationLabel = 'Lancements';

    protected static ?string $modelLabel = 'lancement';

    protected static ?string $pluralModelLabel = 'lancements';

    protected static ?string $slug = 'agents/lancements';

    protected static ?int $navigationSort = 45;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('agent')->withCount('reports'))
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('agent.name')->label('Agent')->weight('medium')->searchable(),
                TextColumn::make('trigger')->label('Déclenché')->formatStateUsing(fn (string $state) => AgentRun::TRIGGERS[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('status')->label('Résultat')->badge()
                    ->formatStateUsing(fn (string $state) => AgentRun::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'launched' => 'success', 'skipped' => 'warning', default => 'danger'
                    })
                    ->description(fn (AgentRun $record) => $record->error),
                TextColumn::make('reports_count')->label('Compte rendu')->alignCenter()
                    ->formatStateUsing(fn (int $state) => $state ? 'Reçu' : '')->placeholder('—')
                    ->url(fn (AgentRun $record) => $record->reports_count ? AgentReportResource::getUrl().'?filters[agent_run_id][value]='.$record->id : null),
                TextColumn::make('text')->label('Texte')->limit(60)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('agent_id')->label('Agent')->options(fn () => Agent::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('status')->label('Résultat')->options(AgentRun::STATUSES),
            ])
            ->recordActions([
                Action::make('session')->label('Session')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->visible(fn (AgentRun $record) => (bool) $record->session_url)
                    ->url(fn (AgentRun $record) => $record->session_url, true),
            ])
            ->emptyStateHeading('Aucun lancement')
            ->emptyStateDescription('Les lancements faits par GAP, à la main ou programmés, s\'affichent ici.');
    }

    public static function getPages(): array
    {
        return ['index' => ListAgentRuns::route('/')];
    }
}
