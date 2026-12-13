<?php

namespace App\Filament\Resources\Agents\Pages;

use App\Filament\Resources\Agents\AgentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAgents extends ManageRecords
{
    protected static string $resource = AgentResource::class;

    protected static ?string $title = 'Agents';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter un agent')->modalWidth('3xl')];
    }
}
