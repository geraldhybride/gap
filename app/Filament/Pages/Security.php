<?php

namespace App\Filament\Pages;

use App\Console\Commands\BackupDatabase;
use App\Filament\Resources\AccessEvents\AccessEventResource;
use App\Http\Middleware\RestrictToFrance;
use App\Models\AccessEvent;
use App\Models\AppSetting;
use App\Services\Security\GeoIp;
use App\Services\Security\TemporaryAccess;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Sécurité : état du blocage hors France (adresse et pays de la connexion en cours, base des pays) et lien de
 * secours, à créer AVANT un déplacement à l'étranger (affiché une seule fois, l'ancien cesse de fonctionner).
 */
class Security extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'Sécurité';

    protected static ?string $title = 'Sécurité';

    protected static ?string $slug = 'securite';

    protected static ?int $navigationSort = 80;

    protected string $view = 'filament.pages.security';

    /** Lien créé à l'instant, montré une seule fois. */
    public ?string $newLink = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newLink')
                ->label(TemporaryAccess::exists() ? 'Nouveau lien de secours' : 'Créer le lien de secours')
                ->icon(Heroicon::OutlinedKey)
                ->requiresConfirmation()
                ->modalHeading('Lien de secours')
                ->modalDescription(TemporaryAccess::exists()
                    ? 'Un nouveau lien remplace l\'ancien, qui ne fonctionnera plus.'
                    : 'Le lien ouvre GAP pendant '.TemporaryAccess::MINUTES.' minutes à l\'adresse qui l\'utilise, hors de France compris. Gardez-le en lieu sûr.')
                ->modalSubmitActionLabel('Créer')
                ->action(function (): void {
                    $this->newLink = TemporaryAccess::newLink();
                    AccessEvent::record('bypass_created', extra: ['email' => auth()->user()?->email]);
                    Notification::make()->title('Lien de secours créé : copiez-le maintenant, il ne sera plus affiché.')->success()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $geoIp = app(GeoIp::class);
        $ip = request()->ip();
        $country = $geoIp->country($ip);
        $tz = config('app.timezone');

        return [
            'enabled' => RestrictToFrance::enabled(),
            'countries' => collect(RestrictToFrance::countries())->map(fn ($code) => GeoIp::name($code))->join(', '),
            'ip' => $ip,
            'country' => GeoIp::isPrivate($ip) ? 'Adresse locale' : GeoIp::name($country),
            'baseDate' => $geoIp->available() && is_file(GeoIp::path()) ? date('d/m/Y', (int) filemtime(GeoIp::path())) : ($geoIp->available() ? 'présente' : null),
            'linkCreated' => TemporaryAccess::createdAt()?->timezone($tz)->format('d/m/Y à H:i'),
            'uses' => array_map(fn (array $use) => [
                'ip' => $use['ip'],
                'at' => CarbonImmutable::parse($use['at'])->timezone($tz)->format('d/m/Y à H:i'),
                'country' => GeoIp::name($geoIp->country($use['ip'])),
            ], array_slice(TemporaryAccess::uses(), 0, 10)),
            'minutes' => TemporaryAccess::MINUTES,
            'attribution' => GeoIp::ATTRIBUTION,
            'summary' => AccessEventResource::summary(7),
            'recent' => AccessEvent::query()->latest('id')->limit(8)->get(),
            'backup' => $this->backup(),
            'historyUrl' => AccessEventResource::getUrl(),
        ];
    }

    /** Dernière sauvegarde de la base ; en alerte si elle a échoué ou date de plus de 36 heures. */
    private function backup(): array
    {
        $last = AppSetting::get(BackupDatabase::SETTING);
        if (! is_array($last)) {
            return ['ok' => false, 'label' => 'aucune pour l\'instant'];
        }
        $at = CarbonImmutable::parse($last['at']);
        $when = $at->timezone(config('app.timezone'))->format('d/m/Y à H:i');

        return $last['ok']
            ? ['ok' => $at->greaterThan(now()->subHours(36)), 'label' => $when.' ('.number_format($last['size'] / 1024, 0, ',', ' ').' Ko)']
            : ['ok' => false, 'label' => 'échec le '.$when.' : '.$last['message']];
    }
}
