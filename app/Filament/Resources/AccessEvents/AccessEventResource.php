<?php

namespace App\Filament\Resources\AccessEvents;

use App\Filament\Resources\AccessEvents\Pages\ListAccessEvents;
use App\Models\AccessEvent;
use App\Services\Security\GeoIp;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Réglages › Historique des accès (0.10.0) : connexions, refus, lien de secours, déconnexions. Lecture seule ;
 * écrit par App\Models\AccessEvent::record() et ::countryRefused(). Gardé 12 mois.
 */
class AccessEventResource extends Resource
{
    protected static ?string $model = AccessEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static ?string $navigationLabel = 'Historique des accès';

    protected static ?string $modelLabel = 'accès';

    protected static ?string $pluralModelLabel = 'historique des accès';

    protected static ?string $slug = 'historique-acces';

    protected static ?int $navigationSort = 81;

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array{logins: int, refused: int, abroad: int, abroadHits: int, bypass: int, days: int} */
    public static function summary(int $days): array
    {
        $since = now()->subDays($days);
        $count = fn (array $types) => AccessEvent::query()->whereIn('type', $types)->where('created_at', '>=', $since);

        return [
            'days' => $days,
            'logins' => $count(['login', 'connector_login'])->count(),
            'refused' => $count(['login_refused'])->count(),
            'abroad' => $count(['country_refused'])->distinct()->count('ip'),
            'abroadHits' => (int) $count(['country_refused'])->sum('hits'),
            'bypass' => $count(['bypass_used'])->count(),
        ];
    }

    public static function countryLabel(?string $code): string
    {
        return $code ? GeoIp::name($code) : '—';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('Le')->dateTime('d/m/Y à H:i:s'),
            TextEntry::make('type')->label('Événement')->badge()
                ->formatStateUsing(fn (string $state) => AccessEvent::TYPES[$state][0] ?? $state)
                ->color(fn (string $state) => AccessEvent::TYPES[$state][1] ?? 'gray'),
            TextEntry::make('email')->label('Compte')->placeholder('—'),
            TextEntry::make('ip')->label('Adresse IP')->placeholder('—')->copyable(),
            TextEntry::make('country')->label('Pays')->formatStateUsing(fn (?string $state) => self::countryLabel($state))->placeholder('—'),
            TextEntry::make('hits')->label('Tentatives')->visible(fn (AccessEvent $record) => $record->type === 'country_refused'),
            TextEntry::make('last_seen_at')->label('Dernière tentative')->dateTime('d/m/Y à H:i:s')
                ->visible(fn (AccessEvent $record) => $record->type === 'country_refused'),
            TextEntry::make('path')->label('Adresse demandée')->placeholder('—')->columnSpanFull(),
            TextEntry::make('user_agent')->label('Navigateur')->placeholder('—')->columnSpanFull(),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('type')->label('Événement')->badge()
                    ->formatStateUsing(fn (string $state) => AccessEvent::TYPES[$state][0] ?? $state)
                    ->color(fn (string $state) => AccessEvent::TYPES[$state][1] ?? 'gray'),
                TextColumn::make('ip')->label('Adresse IP')->searchable()->copyable()->fontFamily('mono')->size('sm'),
                TextColumn::make('country')->label('Pays')->formatStateUsing(fn (?string $state) => self::countryLabel($state))->placeholder('—'),
                TextColumn::make('email')->label('Compte')->placeholder('—')->searchable()->toggleable(),
                TextColumn::make('hits')->label('Tentatives')->alignEnd()
                    ->formatStateUsing(fn (int $state, AccessEvent $record) => $record->type === 'country_refused' ? $state : '')
                    ->toggleable(),
                TextColumn::make('path')->label('Adresse demandée')->limit(40)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            // Rangé par pays (0.18.1), dans l'ordre de la carte : le plus de tentatives d'abord, pays inconnu à la fin.
            ->groups([
                Group::make('country')->label('Pays')->titlePrefixedWithLabel(false)->collapsible()
                    ->getTitleFromRecordUsing(fn (AccessEvent $record) => GeoIp::name($record->country))
                    ->orderQueryUsing(fn (Builder $query) => $query
                        ->orderByRaw('CASE WHEN access_events.country IS NULL THEN 1 ELSE 0 END')
                        ->orderByDesc(AccessEvent::query()->from('access_events', 'totals')->selectRaw('SUM(totals.hits)')
                            ->whereColumn('totals.country', 'access_events.country')->whereIn('totals.type', AccessEvent::ATTEMPTS))
                        ->orderBy('access_events.country')),
            ])
            ->defaultGroup('country')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->filters([
                SelectFilter::make('type')->label('Événement')->multiple()
                    ->options(collect(AccessEvent::TYPES)->map(fn (array $type) => $type[0])->all()),
                SelectFilter::make('country')->label('Pays')
                    ->options(fn () => AccessEvent::query()->whereNotNull('country')->distinct()->pluck('country')
                        ->mapWithKeys(fn (string $code) => [$code => GeoIp::name($code)])->sort()->all()),
                Filter::make('recent')->label('7 derniers jours')
                    ->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(7))),
            ])
            ->recordActions([ViewAction::make()->label('Voir')->modalHeading('Accès')])
            ->emptyStateHeading('Aucun accès enregistré')
            ->emptyStateDescription('Les connexions, les refus et l\'usage du lien de secours s\'inscrivent ici.');
    }

    public static function getPages(): array
    {
        return ['index' => ListAccessEvents::route('/')];
    }
}
