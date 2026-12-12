<?php

namespace App\Console\Commands;

use App\Http\Middleware\RestrictToFrance;
use App\Models\AppSetting;
use App\Services\Security\GeoIp;
use App\Services\Security\TemporaryAccess;
use Illuminate\Console\Command;

/**
 * Secours du blocage hors France, en SSH : état, coupure (off), remise en marche (on), nouveau lien de secours (lien).
 */
class CountryFilter extends Command
{
    protected $signature = 'gap:filtre {action=etat : etat, on, off ou lien}';

    protected $description = 'Blocage hors France : état, marche / arrêt, nouveau lien de secours';

    public function handle(GeoIp $geoIp): int
    {
        switch ($this->argument('action')) {
            case 'on':
                AppSetting::put(RestrictToFrance::SETTING, true);
                $this->info('Blocage hors France remis en marche.');
                break;

            case 'off':
                AppSetting::put(RestrictToFrance::SETTING, false);
                $this->warn('Blocage hors France coupé : GAP est ouvert depuis tous les pays (connexion Google toujours obligatoire).');
                break;

            case 'lien':
                $this->info('Nouveau lien de secours (l\'ancien ne fonctionne plus) :');
                $this->line(TemporaryAccess::newLink());
                $this->line('Il ouvre GAP pendant '.TemporaryAccess::MINUTES.' minutes à l\'adresse qui l\'ouvre.');
                break;

            case 'etat':
                $this->line('Blocage : '.(RestrictToFrance::enabled() ? 'en marche' : 'COUPÉ'));
                $this->line('Pays acceptés : '.implode(', ', RestrictToFrance::countries()));
                $this->line('Base des pays : '.($geoIp->available()
                    ? 'présente, du '.date('d/m/Y', (int) filemtime(GeoIp::path()))
                    : 'ABSENTE (rien n\'est bloqué) : php artisan geoip:update'));
                $this->line('Lien de secours : '.(TemporaryAccess::exists() ? 'créé le '.TemporaryAccess::createdAt()?->timezone(config('app.timezone'))->format('d/m/Y à H:i') : 'aucun'));
                break;

            default:
                $this->error('Action inconnue : etat, on, off ou lien.');

                return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
