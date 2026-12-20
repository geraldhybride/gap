<?php

namespace App\Filament\Resources\AccessEvents\Pages;

use App\Filament\Resources\AccessEvents\AccessEventResource;
use App\Models\AccessEvent;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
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
