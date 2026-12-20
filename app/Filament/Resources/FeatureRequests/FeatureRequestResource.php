<?php

namespace App\Filament\Resources\FeatureRequests;

use App\Enums\RequestStatus;
use App\Filament\Resources\FeatureRequests\Pages\ManageFeatureRequests;
use App\Filament\Support\FeatureRequestForm;
use App\Models\FeatureRequest;
use App\Support\AppVersion;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Demandes de fonctionnalités pour GAP (0.8.11) : idées de Gérald ou de Claude, par rubrique. Onglets par statut
 * (page ManageFeatureRequests) ; actions Accepter, Commencer, Livrer (version), Refuser (motif), Rouvrir. Une version
 * de CHANGELOG.md qui cite « demande n° X » la marque livrée (App\Support\ChangelogDeliveries).
 */
class FeatureRequestResource extends Resource
{
    protected static ?string $model = FeatureRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static ?string $navigationLabel = 'Demandes';

    protected static ?string $modelLabel = 'demande';

    protected static ?string $pluralModelLabel = 'demandes';

    protected static ?string $slug = 'demandes';

    protected static ?int $navigationSort = 91;

    public static function form(Schema $schema): Schema
    {
        return $schema->components(FeatureRequestForm::components())->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('N°')->sortable()->width('4rem')->color('gray')
                    ->formatStateUsing(fn (int $state) => '#'.$state),
                TextColumn::make('title')->label('Demande')->weight('medium')->wrap()
                    ->searchable(['title', 'description'])
                    ->description(fn (FeatureRequest $record) => Str::limit((string) $record->description, 160)),
                TextColumn::make('section')->label('Rubrique')->badge()->color('gray')->sortable()
                    ->formatStateUsing(fn (FeatureRequest $record) => $record->sectionLabel()),
                TextColumn::make('priority')->label('Priorité')->sortable()->placeholder('—')
                    ->formatStateUsing(fn (FeatureRequest $record) => $record->priorityLabel())
                    ->color(fn (FeatureRequest $record) => match ($record->priority) {
                        1 => 'danger', 3 => 'gray', default => null,
                    }),
                TextColumn::make('status')->label('Statut')->badge()->sortable(),
                TextColumn::make('version')->label('Version')->placeholder('—')
                    ->state(fn (FeatureRequest $record) => $record->delivered_version ?? $record->target_version)
                    ->description(fn (FeatureRequest $record) => match (true) {
                        $record->delivered_version !== null => 'livrée',
                        $record->target_version !== null => 'prévue',
                        default => null,
                    }),
                TextColumn::make('created_at')->label('Déposée le')->date('d/m/Y')->sortable()
                    ->description(fn (FeatureRequest $record) => $record->source === 'claude' ? ($record->author ?: 'Claude') : null),
            ])
            ->defaultSort(fn (Builder $query) => $query->ordered())
            ->filters([
                SelectFilter::make('section')->label('Rubrique')->options(FeatureRequest::sections())->multiple(),
                SelectFilter::make('priority')->label('Priorité')->options(FeatureRequest::PRIORITIES),
                SelectFilter::make('source')->label('Déposée par')->options(['app' => 'Gérald', 'claude' => 'Claude']),
            ])
            ->persistFiltersInSession()
            ->recordAction('view')
            ->recordActions([
                self::moveAction('accept', 'Accepter', RequestStatus::Accepted, Heroicon::OutlinedHandThumbUp, 'info')
                    ->visible(fn (FeatureRequest $record) => $record->status === RequestStatus::Requested),
                self::moveAction('start', 'Commencer', RequestStatus::InProgress, Heroicon::OutlinedWrenchScrewdriver, 'warning')
                    ->visible(fn (FeatureRequest $record) => $record->status === RequestStatus::Accepted),
                self::deliverAction()
                    ->visible(fn (FeatureRequest $record) => $record->status === RequestStatus::InProgress),
                ActionGroup::make([
                    ViewAction::make()->label('Lire')->modalWidth('2xl')
                        ->modalHeading(fn (FeatureRequest $record) => $record->title)
                        ->schema([])
                        ->modalContent(fn (FeatureRequest $record) => view('filament.requests.read', ['request' => $record])),
                    EditAction::make()->label('Modifier')->modalWidth('2xl'),
                    self::moveAction('acceptMenu', 'Accepter', RequestStatus::Accepted, Heroicon::OutlinedHandThumbUp, 'info')
                        ->visible(fn (FeatureRequest $record) => in_array($record->status, [RequestStatus::InProgress], true)),
                    self::moveAction('startMenu', 'Commencer', RequestStatus::InProgress, Heroicon::OutlinedWrenchScrewdriver, 'warning')
                        ->visible(fn (FeatureRequest $record) => $record->status === RequestStatus::Requested),
                    self::deliverAction('deliverMenu')
                        ->visible(fn (FeatureRequest $record) => in_array($record->status, [RequestStatus::Requested, RequestStatus::Accepted], true)),
                    Action::make('reject')->label('Refuser')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->modalHeading(fn (FeatureRequest $record) => 'Refuser « '.$record->title.' »')
                        ->schema([Textarea::make('rejection_reason')->label('Motif')->required()->rows(3)])
                        ->modalSubmitActionLabel('Refuser')
                        ->action(fn (FeatureRequest $record, array $data) => $record->update(['status' => RequestStatus::Rejected] + $data))
                        ->successNotificationTitle('Demande refusée')
                        ->visible(fn (FeatureRequest $record) => $record->status->isOpen()),
                    self::moveAction('reopen', 'Rouvrir', RequestStatus::Requested, Heroicon::OutlinedArrowUturnLeft, 'gray')
                        ->requiresConfirmation()
                        ->modalDescription('La demande revient au statut « Demande » ; ses dates d\'étape, sa version livrée et son motif de refus sont effacés.')
                        ->visible(fn (FeatureRequest $record) => ! $record->status->isOpen()),
                    DeleteAction::make()->label('Supprimer'),
                ])->icon(Heroicon::OutlinedEllipsisVertical),
            ])
            ->paginated([25, 50, 100])
            ->emptyStateIcon(Heroicon::OutlinedLightBulb)
            ->emptyStateHeading('Aucune demande')
            ->emptyStateDescription('Une idée pour GAP ? Bouton « Idée » de la barre du haut, « Nouvelle demande », ou demandez à Claude de la déposer.');
    }

    private static function moveAction(string $name, string $label, RequestStatus $status, Heroicon $icon, string $color): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)
            ->action(fn (FeatureRequest $record) => $record->update(['status' => $status]))
            ->successNotificationTitle('Demande : '.mb_strtolower($status->getLabel()));
    }

    private static function deliverAction(string $name = 'deliver'): Action
    {
        return Action::make($name)->label('Livrer')->icon(Heroicon::OutlinedCheckBadge)->color('success')
            ->modalHeading(fn (FeatureRequest $record) => 'Livrer « '.$record->title.' »')
            ->modalDescription('Sans action ici, citer « demande n° X » dans le journal d\'une version la marque livrée toute seule.')
            ->schema([TextInput::make('delivered_version')->label('Version')->required()->maxLength(20)
                ->default(fn (FeatureRequest $record) => $record->target_version ?: AppVersion::number())])
            ->modalSubmitActionLabel('Livrer')
            ->action(fn (FeatureRequest $record, array $data) => $record->update(['status' => RequestStatus::Delivered] + $data))
            ->successNotificationTitle('Demande livrée');
    }

    public static function getPages(): array
    {
        return ['index' => ManageFeatureRequests::route('/')];
    }
}
