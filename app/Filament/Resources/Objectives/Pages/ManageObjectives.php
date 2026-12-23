<?php

namespace App\Filament\Resources\Objectives\Pages;

use App\Enums\ObjectiveStatus;
use App\Filament\Resources\Objectives\ObjectiveResource;
use App\Models\Objective;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageObjectives extends ManageRecords
{
    protected static string $resource = ObjectiveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvel objectif')->icon(Heroicon::OutlinedPlus)->createAnother(false)
                ->successRedirectUrl(fn (Objective $record) => ObjectiveResource::getUrl('view', ['record' => $record])),
        ];
    }

    public function getTabs(): array
    {
        return [
            'ouverts' => Tab::make('En cours')->badge(Objective::query()->open()->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->open()),
            'atteints' => Tab::make('Atteints')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ObjectiveStatus::Achieved)),
            'tous' => Tab::make('Tous'),
        ];
    }
}
