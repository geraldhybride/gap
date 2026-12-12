<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Pages\Tasks;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageTasks extends ManageRecords
{
    protected static string $resource = TaskResource::class;

    protected static ?string $title = 'Tâches';

    public function mount(): void
    {
        parent::mount();
        Tasks::remember('liste');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvelle tâche')->icon(Heroicon::OutlinedPlus)->modalWidth('3xl'),
        ];
    }
}
