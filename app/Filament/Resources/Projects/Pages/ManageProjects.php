<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageProjects extends ManageRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouveau projet')->icon(Heroicon::OutlinedPlus)->createAnother(false)
                ->successRedirectUrl(fn (Project $record) => ProjectResource::getUrl('view', ['record' => $record])),
        ];
    }

    public function getTabs(): array
    {
        return [
            'ouverts' => Tab::make('Ouverts')->badge(Project::query()->open()->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->open()),
            'termines' => Tab::make('Terminés')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'done')),
            'tous' => Tab::make('Tous'),
        ];
    }
}
