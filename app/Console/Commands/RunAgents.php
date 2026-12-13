<?php

namespace App\Console\Commands;

use App\Services\Agents\RoutineTrigger;
use Illuminate\Console\Command;

/** Lancements programmés des agents (0.6.0), chaque minute par le planificateur. */
class RunAgents extends Command
{
    protected $signature = 'agents:lancer';

    protected $description = 'Lance les agents (tâches planifiées de claude.ai) dont l\'heure programmée est arrivée';

    public function handle(RoutineTrigger $trigger): int
    {
        foreach ($trigger->runDue() as $run) {
            $this->line($run->agent->name.' : '.$run->statusLabel().($run->error ? ' — '.$run->error : ''));
        }

        return self::SUCCESS;
    }
}
