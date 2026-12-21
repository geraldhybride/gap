<?php

namespace App\Console\Commands;

use App\Services\Hm\HmSettings;
use App\Services\Hm\HmSyncer;
use Illuminate\Console\Command;
use Throwable;

/** Relit les clients de Hybride Manager (planifiée chaque nuit) ; --cle lit une nouvelle clé sur l'entrée standard. */
class HmSync extends Command
{
    protected $signature = 'hm:sync {--cle : enregistre d\'abord la clé de l\'API lue sur l\'entrée standard (jamais affichée)}';

    protected $description = 'Relit la liste des clients de Hybride Manager';

    public function handle(HmSyncer $syncer): int
    {
        if ($this->option('cle')) {
            $key = trim((string) stream_get_contents(STDIN));
            if ($key === '') {
                $this->error('Aucune clé reçue sur l\'entrée standard.');

                return self::FAILURE;
            }
            HmSettings::setApiKey($key);
            $this->info('Clé enregistrée (chiffrée).');
        }

        try {
            $result = $syncer->sync();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$result['read']} clients lus : {$result['created']} nouveaux, {$result['updated']} modifiés, {$result['missing']} absents de HM.");
        if ($result['orders'] !== null) {
            $this->line("{$result['orders']} bon(s) de commande actif(s).");
        }

        return self::SUCCESS;
    }
}
