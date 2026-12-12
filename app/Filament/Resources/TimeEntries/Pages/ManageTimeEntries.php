<?php

namespace App\Filament\Resources\TimeEntries\Pages;

use App\Filament\Resources\TimeEntries\TimeEntryResource;
use App\Filament\Support\TimeActions;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageTimeEntries extends ManageRecords
{
    protected static string $resource = TimeEntryResource::class;

    protected static ?string $title = 'Temps';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('logTime')->label('Saisir du temps')->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Temps passé')->modalWidth('lg')->modalSubmitActionLabel('Enregistrer')
                ->schema(TimeActions::logSchema(withTarget: true))
                ->action(fn (array $data) => TimeActions::saveLog($data)),
        ];
    }
}
