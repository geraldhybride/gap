<?php

namespace App\Console\Commands;

use App\Models\AccessDetail;
use App\Services\Security\GeoIp;
use Illuminate\Console\Command;

/**
 * Nom de machine (DNS inverse) des adresses de l'historique des accès (0.19.0). Fait après coup, par le planificateur :
 * une recherche peut durer plusieurs secondes, jamais pendant la tentative elle-même.
 */
class ResolveHostnames extends Command
{
    protected $signature = 'acces:noms {--limite=20 : adresses cherchées au plus}';

    protected $description = 'Cherche le nom de machine des adresses IP de l\'historique des accès';

    public function handle(): int
    {
        $ips = AccessDetail::query()->whereNull('hostname')->whereNotNull('ip')->distinct()->limit((int) $this->option('limite'))->pluck('ip');

        foreach ($ips as $ip) {
            $name = GeoIp::isPrivate($ip) ? '' : $this->lookup($ip);
            AccessDetail::query()->where('ip', $ip)->whereNull('hostname')->update(['hostname' => mb_substr(mb_scrub($name), 0, 250)]);
        }

        $this->info($ips->count().' adresse(s) traitée(s).');

        return self::SUCCESS;
    }

    protected function lookup(string $ip): string
    {
        $name = @gethostbyaddr($ip);

        return $name === false || $name === $ip ? '' : $name;
    }
}
