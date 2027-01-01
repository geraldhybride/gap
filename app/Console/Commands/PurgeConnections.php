<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Passport\Client;

/**
 * Nettoyage des connexions OAuth (0.21.1), chaque nuit : jetons et codes expirés depuis plus de 31 jours (le
 * renouvellement dure 30 jours), et clients enregistrés sans jamais avoir été autorisés. Un client qui a servi est
 * gardé : Claude réutilise son numéro pour se reconnecter.
 */
class PurgeConnections extends Command
{
    private const HOURS = 744;

    protected $signature = 'connexions:purger';

    protected $description = 'Efface les jetons expirés et les connexions Claude jamais autorisées';

    public function handle(): int
    {
        // Avant la purge des jetons. Au-delà de 31 jours, l'absence de jeton ne prouve plus rien : client gardé.
        $clients = Client::query()->whereKeyNot(config('gap.extension.client_id'))
            ->whereBetween('created_at', [now()->subHours(self::HOURS), now()->subDay()])
            ->whereDoesntHave('tokens')->whereDoesntHave('authCodes')->delete();
        $this->info($clients.' connexion(s) jamais autorisée(s) effacée(s).');

        return $this->call('passport:purge', ['--expired' => true, '--hours' => self::HOURS]);
    }
}
