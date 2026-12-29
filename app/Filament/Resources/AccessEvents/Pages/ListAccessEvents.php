<?php

namespace App\Filament\Resources\AccessEvents\Pages;

use App\Filament\Resources\AccessEvents\AccessEventResource;
use App\Models\AccessEvent;
use App\Services\Security\GeoIp;
use App\Support\WorldMap;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListAccessEvents extends ListRecords
{
    protected static string $resource = AccessEventResource::class;

    protected static ?string $title = 'Historique des accès';

    public function getSubheading(): ?string
    {
        $s = AccessEventResource::summary(7);

        return 'Sur 7 jours : '.$s['logins'].' connexion'.($s['logins'] > 1 ? 's' : '')
            .' · '.$s['refused'].' connexion'.($s['refused'] > 1 ? 's' : '').' refusée'.($s['refused'] > 1 ? 's' : '')
            .' · '.$s['abroadHits'].' tentative'.($s['abroadHits'] > 1 ? 's' : '').' hors de France ('.$s['abroad'].' adresse'.($s['abroad'] > 1 ? 's' : '').')'
            .' · lien de secours utilisé '.$s['bypass'].' fois. Historique gardé 12 mois.';
    }

    /** Onglets, carte du monde (0.18.0), tableau. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            View::make('filament.pages.access-map'),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * Carte du monde (0.18.0) : tentatives de connexion par pays, avec l'onglet et les filtres du tableau, les plus
     * nombreuses d'abord. La surface de la bulle suit le nombre de tentatives. « point » null : pays inconnu.
     *
     * @return array{attempts: int, countries: list<array{code: string, name: string, addresses: int, attempts: int, refused: int, point: ?array{float|int, float|int}, radius: float}>}
     */
    public function origins(): array
    {
        $refused = "'".implode("', '", AccessEvent::REFUSED)."'";
        $rows = $this->getFilteredTableQuery()->toBase()->reorder()->whereIn('type', AccessEvent::ATTEMPTS)
            ->select('country')
            ->selectRaw("COUNT(DISTINCT ip) AS addresses, SUM(hits) AS attempts, SUM(CASE WHEN type IN ($refused) THEN hits ELSE 0 END) AS refused")
            ->groupBy('country')->orderByDesc('attempts')->orderBy('country')->get();
        $max = max(1, (int) $rows->max('attempts'));

        return [
            'attempts' => (int) $rows->sum('attempts'),
            'countries' => $rows->map(fn (object $row) => [
                'code' => (string) $row->country,
                'name' => GeoIp::name($row->country),
                'addresses' => (int) $row->addresses,
                'attempts' => (int) $row->attempts,
                'refused' => (int) $row->refused,
                'point' => WorldMap::POINTS[$row->country] ?? null,
                'radius' => round(max(5, 28 * sqrt($row->attempts / $max)), 1),
            ])->all(),
        ];
    }

    public function getTabs(): array
    {
        $tab = fn (string $label, array $types) => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $types ? $query->whereIn('type', $types) : $query);

        return [
            'tout' => $tab('Tout', []),
            'connexions' => $tab('Connexions', ['login', 'connector_login', 'logout']),
            'refus' => $tab('Refus', ['login_refused', 'country_refused'])
                ->badge(fn () => AccessEvent::query()->whereIn('type', ['login_refused', 'country_refused'])
                    ->where('created_at', '>=', now()->subDays(7))->count() ?: null)->badgeColor('warning'),
            'secours' => $tab('Lien de secours', ['bypass_created', 'bypass_used']),
        ];
    }
}
