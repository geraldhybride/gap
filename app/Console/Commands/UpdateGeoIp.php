<?php

namespace App\Console\Commands;

use App\Services\Security\GeoIp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use RuntimeException;
use Throwable;

/**
 * Base des pays « DB-IP Lite » : téléchargée chaque mois (le 5, base du mois, sinon celle du mois d'avant),
 * vérifiée, puis mise en place d'un coup. Depuis la 0.19.0, aussi les bases des villes et des opérateurs (historique des
 * accès) : leur absence n'est pas une erreur. Sert au blocage hors France (App\Http\Middleware\RestrictToFrance). Repris de Hybride Manager.
 */
class UpdateGeoIp extends Command
{
    protected $signature = 'geoip:update';

    protected $description = 'Télécharge les bases DB-IP Lite : pays, villes, opérateurs (géolocalisation des adresses IP)';

    public function handle(): int
    {
        $dir = dirname(GeoIp::path());
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $country = $this->download('country', 'Base des pays');
        // Pour information seulement (historique des accès) : le blocage hors France n'en dépend pas.
        $this->download('city', 'Base des villes');
        $this->download('asn', 'Base des opérateurs');

        return $country ? self::SUCCESS : self::FAILURE;
    }

    /** Écrit directement sur le disque, sans tout garder en mémoire : la base des villes dépasse 100 Mo. */
    private function download(string $base, string $label): bool
    {
        $archive = GeoIp::path($base).'.gz.tmp';
        $tmp = GeoIp::path($base).'.tmp';

        try {
            foreach ([now(), now()->subMonthNoOverflow()] as $month) {
                try {
                    $response = Http::timeout(300)->withHeaders(['User-Agent' => 'GAP/1.0'])->sink($archive)
                        ->get('https://download.db-ip.com/free/dbip-'.$base.'-lite-'.$month->format('Y-m').'.mmdb.gz');
                } catch (Throwable $e) {
                    $this->warn($label.', téléchargement impossible : '.$e->getMessage());

                    continue;
                }
                if (! $response->successful()) {
                    continue;
                }

                try {
                    $this->decompress($archive, $tmp);
                    (new Reader($tmp))->close();   // base valable ?
                } catch (Throwable $e) {
                    $this->error($label.' invalide : '.$e->getMessage());

                    return false;
                }

                rename($tmp, GeoIp::path($base));
                $this->info($label.' à jour ('.$month->format('m/Y').', '.round(filesize(GeoIp::path($base)) / 1048576, 1).' Mo).');

                return true;
            }
        } finally {
            foreach ([$archive, $tmp] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }

        $this->error($label.' : rien de disponible pour ce mois ni le précédent.');

        return false;
    }

    private function decompress(string $archive, string $target): void
    {
        $in = gzopen($archive, 'rb');
        $out = fopen($target, 'wb');
        try {
            if (! $in || ! $out || ! stream_copy_to_stream($in, $out)) {
                throw new RuntimeException('fichier reçu illisible');
            }
        } finally {
            $in && gzclose($in);
            $out && fclose($out);
        }
    }
}
