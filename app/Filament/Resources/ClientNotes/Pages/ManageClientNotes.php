<?php

namespace App\Filament\Resources\ClientNotes\Pages;

use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Models\ClientNote;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageClientNotes extends ManageRecords
{
    protected static string $resource = ClientNoteResource::class;

    protected static ?string $title = 'Notes d\'intervention';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvelle note')->icon(Heroicon::OutlinedPencilSquare)
                ->url(ClientNoteResource::getUrl('create')),
        ];
    }

    /** Onglets Toutes / Favoris (0.10.5) ; les favoris, du plus récemment ajouté au plus ancien. */
    public function getTabs(): array
    {
        $favorites = ClientNote::query()->favorites()->count();

        return [
            'toutes' => Tab::make('Toutes'),
            'favoris' => Tab::make('Favoris')->icon(Heroicon::Star)
                ->badge($favorites ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->favorites()->reorder()->orderByDesc('favorited_at')),
        ];
    }
}
