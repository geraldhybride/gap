<?php

namespace App\Filament\Resources\ClientNotes;

use App\Filament\Resources\ClientNotes\Pages\CreateClientNote;
use App\Filament\Resources\ClientNotes\Pages\EditClientNote;
use App\Filament\Resources\ClientNotes\Pages\ManageClientNotes;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Support\ClientNoteForm;
use App\Models\ClientNote;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Rubrique Notes (0.7.9) : toutes les notes d'intervention, tous clients confondus, de la plus récente à la plus
 * ancienne. Recherche dans le titre, le contenu et le nom du client ; filtres client, période, avec documents ;
 * regroupement par mois ou par client. Lire, ouvrir, supprimer, et « Nouvelle note » avec le choix du client.
 * 0.9.0 : une note s'écrit sur sa propre page (CreateClientNote, EditClientNote), plus dans une fenêtre.
 * 0.10.5 : favoris (étoile de la liste et de la page de note, onglet « Favoris » de ManageClientNotes).
 */
class ClientNoteResource extends Resource
{
    protected static ?string $model = ClientNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static ?string $navigationLabel = 'Notes';

    protected static ?string $modelLabel = 'note';

    protected static ?string $pluralModelLabel = 'notes';

    protected static ?string $slug = 'notes';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components(ClientNoteForm::components())->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'tasks']))
            ->columns([
                // 0.10.5 : étoile cliquable, met la note en favori ou l'en retire.
                IconColumn::make('favorite')->label('')->width('2.5rem')->alignCenter()
                    ->state(fn (ClientNote $record) => $record->isFavorite())
                    ->icon(fn (bool $state) => $state ? Heroicon::Star : Heroicon::OutlinedStar)
                    ->color(fn (bool $state) => $state ? 'warning' : 'gray')
                    ->tooltip(fn (bool $state) => $state ? 'Retirer des favoris' : 'Mettre en favori')
                    ->action(fn (ClientNote $record) => $record->toggleFavorite()),
                TextColumn::make('occurred_on')->label('Date')->date('d/m/Y')->sortable()->width('7rem'),
                TextColumn::make('client.name')->label('Client')->searchable()->sortable()->wrap()
                    ->url(fn (ClientNote $record) => ClientResource::getUrl('view', ['record' => $record->client_id]).'#notes')
                    ->color('primary'),
                TextColumn::make('title')->label('Note')->weight('medium')->wrap()
                    ->searchable(['title', 'body'])
                    ->description(fn (ClientNote $record) => Str::limit(self::plainText($record->body), 160)),
                TextColumn::make('documents')->label('Documents')->alignCenter()
                    ->state(fn (ClientNote $record) => count($record->attachments ?? []) ?: null)
                    ->icon(Heroicon::OutlinedPaperClip)->color('gray')->placeholder(''),
                TextColumn::make('tasks.name')->label('Tâches liées')->placeholder('—')->wrap()->listWithLineBreaks()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('occurred_on')->orderByDesc('id'))
            ->groups([
                Group::make('occurred_on')->label('Mois')
                    ->getKeyFromRecordUsing(fn (ClientNote $record) => $record->occurred_on->format('Y-m'))
                    ->getTitleFromRecordUsing(fn (ClientNote $record) => Str::ucfirst($record->occurred_on->locale('fr')->translatedFormat('F Y')))
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderBy('occurred_on', 'desc'))
                    ->collapsible(),
                Group::make('client.name')->label('Client')->collapsible(),
            ])
            ->filters([
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable()->preload(),
                Filter::make('period')->label('Période')
                    ->schema([
                        DatePicker::make('from')->label('Du')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label('Au')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('occurred_on', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('occurred_on', '<=', $date)))
                    ->indicateUsing(function (array $data): array {
                        $out = [];
                        if ($data['from'] ?? null) {
                            $out[] = 'Du '.Carbon::parse($data['from'])->format('d/m/Y');
                        }
                        if ($data['until'] ?? null) {
                            $out[] = 'Au '.Carbon::parse($data['until'])->format('d/m/Y');
                        }

                        return $out;
                    }),
                TernaryFilter::make('with_documents')->label('Documents')
                    ->trueLabel('Avec documents')->falseLabel('Sans document')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('attachments')->where('attachments', '!=', '[]'),
                        false: fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('attachments')->orWhere('attachments', '[]')),
                    ),
            ])
            ->recordActions([
                ViewAction::make()->label('Lire')->modalWidth('3xl')
                    ->modalHeading(fn (ClientNote $record) => $record->title)
                    ->schema([])
                    ->modalContent(fn (ClientNote $record) => view('filament.notes.read', ['note' => $record]))
                    ->extraModalFooterActions(fn (ClientNote $record) => [
                        Action::make('open')->label('Ouvrir la note')->icon(Heroicon::OutlinedPencilSquare)
                            ->url(self::getUrl('edit', ['record' => $record])),
                    ]),
                // 0.9.0 : la note s'écrit sur sa propre page.
                EditAction::make()->label('Ouvrir')->url(fn (ClientNote $record) => self::getUrl('edit', ['record' => $record])),
                DeleteAction::make()->label('Supprimer')
                    ->modalDescription('La note et ses documents seront effacés définitivement.'),
            ])
            ->recordAction('view')
            ->paginated([25, 50, 100])
            ->emptyStateHeading('Aucune note')
            ->emptyStateDescription('Les notes d\'intervention écrites sur les fiches clients, ou ici avec « Nouvelle note », se retrouvent dans cette liste.');
    }

    /** Texte brut du contenu, pour l'extrait de la liste. */
    public static function plainText(?string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>', '</h3>'], ' ', (string) $html)));

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageClientNotes::route('/'),
            'create' => CreateClientNote::route('/nouvelle'),
            'edit' => EditClientNote::route('/{record}'),
        ];
    }
}
