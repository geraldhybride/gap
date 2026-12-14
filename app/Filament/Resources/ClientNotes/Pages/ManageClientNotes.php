<?php

namespace App\Filament\Resources\ClientNotes\Pages;

use App\Filament\Resources\ClientNotes\ClientNoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageClientNotes extends ManageRecords
{
    protected static string $resource = ClientNoteResource::class;

    protected static ?string $title = 'Notes d\'intervention';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvelle note')->icon(Heroicon::OutlinedPencilSquare)
                ->modalHeading('Nouvelle note')->modalWidth('3xl')->createAnother(false),
        ];
    }
}
