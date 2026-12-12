<?php

namespace App\Filament\Resources\TaskOptions\Pages;

use App\Filament\Resources\TaskOptions\TaskOptionResource;
use App\Models\TaskOption;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageTaskOptions extends ManageRecords
{
    protected static string $resource = TaskOptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ajouter une valeur')->icon(Heroicon::OutlinedPlus)
                ->mutateDataUsing(fn (array $data) => $data + ['sort' => (int) TaskOption::query()->where('field', $data['field'])->max('sort') + 1]),
        ];
    }
}
