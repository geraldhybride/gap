<?php

namespace App\Console\Commands;

use App\Support\ChangelogDeliveries;
use Illuminate\Console\Command;

/** Marque livrées les demandes citées (« demande n° X ») dans CHANGELOG.md (planifiée, et lancée au déploiement). */
class DeliverRequests extends Command
{
    protected $signature = 'demandes:livrer';

    protected $description = 'Marque livrées les demandes citées dans le journal des modifications';

    public function handle(): int
    {
        $delivered = ChangelogDeliveries::deliver();

        foreach ($delivered as $request) {
            $this->line('Demande n° '.$request->id.' livrée en '.$request->delivered_version.' : '.$request->title);
        }
        $this->info(count($delivered) ? count($delivered).' demande(s) livrée(s).' : 'Aucune demande à livrer.');

        return self::SUCCESS;
    }
}
