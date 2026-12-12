<?php

namespace App\Console\Commands;

use App\Services\Security\GeoIp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Base des pays « DB-IP Lite » : téléchargée chaque mois (le 5, base du mois, sinon celle du mois d'avant),
 * vérifiée, puis mise en place d'un coup. Sert au blocage hors France (App\Http\Middleware\RestrictToFrance). Repris de Hybride Manager.
 */
class UpdateGeoIp extends Command
{
    protected $signature = 'geoip:update';

    protected $description = 'Télécharge la base des pays DB-IP Lite (géolocalisation des adresses IP)';

    public function handle(): int
    {
        $dir = dirname(GeoIp::path());
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        foreach ([now(), now()->subMonthNoOverflow()] as $month) {
            $url = 'https://download.db-ip.com/free/dbip-country-lite-'.$month->format('Y-m').'.mmdb.gz';
            try {
                $response = Http::timeout(120)->withHeaders(['User-Agent' => 'GAP/1.0'])->get($url);
            } catch (Throwable $e) {
                $this->warn('Téléchargement impossible : '.$e->getMessage());

                continue;
            }
            if (! $response->successful()) {
                continue;
            }

            $data = @gzdecode($response->body());
            $tmp = $dir.'/dbip-country-lite.mmdb.tmp';
            if ($data === false || file_put_contents($tmp, $data) === false) {
                $this->error('Fichier reçu illisible.');

                return self::FAILURE;
            }

            try {
                (new Reader($tmp))->close();   // base valable ?
            } catch (Throwable $e) {
                @unlink($tmp);
                $this->error('Base invalide : '.$e->getMessage());

                return self::FAILURE;
            }

            rename($tmp, GeoIp::path());
            $this->info('Base des pays à jour ('.$month->format('m/Y').', '.round(strlen($data) / 1048576, 1).' Mo).');

            return self::SUCCESS;
        }

        $this->error('Aucune base DB-IP disponible pour ce mois ni le précédent.');

        return self::FAILURE;
    }
}
