<?php

namespace App\Filament\Resources\FeatureRequests\Pages;

use App\Enums\RequestStatus;
use App\Filament\Resources\FeatureRequests\FeatureRequestResource;
use App\Models\FeatureRequest;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageFeatureRequests extends ManageRecords
{
    protected static string $resource = FeatureRequestResource::class;

    protected static ?string $title = 'Demandes de fonctionnalités';

    /** Onglets : clé (dans l'adresse, ?tab=) => [libellé, statuts]. */
    public const STATUS_TABS = [
        'ouvertes' => ['Ouvertes', [RequestStatus::Requested, RequestStatus::Accepted, RequestStatus::InProgress]],
        'a-trier' => ['À trier', [RequestStatus::Requested]],
        'acceptees' => ['Acceptées', [RequestStatus::Accepted]],
        'en-cours' => ['En cours', [RequestStatus::InProgress]],
        'livrees' => ['Livrées', [RequestStatus::Delivered]],
        'refusees' => ['Refusées', [RequestStatus::Rejected]],
        'toutes' => ['Toutes', []],
    ];

    public function getSubheading(): ?string
    {
        return 'Les idées d\'évolution de GAP, déposées ici, par le bouton « Idée » ou par Claude.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvelle demande')->icon(Heroicon::OutlinedLightBulb)
                ->modalHeading('Nouvelle demande')->modalWidth('2xl')->createAnother(false)
                ->mutateDataUsing(fn (array $data) => $data + ['author' => auth()->user()?->name ?: 'Gérald', 'source' => 'app']),
        ];
    }

    public function getTabs(): array
    {
        $counts = FeatureRequest::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $tabs = [];

        foreach (self::STATUS_TABS as $key => [$label, $statuses]) {
            $values = array_map(fn (RequestStatus $s) => $s->value, $statuses);
            $count = $values === [] ? $counts->sum() : $counts->only($values)->sum();
            $tabs[$key] = Tab::make($label)
                ->badge($count ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $values === [] ? $query : $query->whereIn('status', $values));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string
    {
        return 'ouvertes';
    }
}
