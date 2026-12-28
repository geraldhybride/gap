<?php

namespace App\Console\Commands;

use App\Models\TaskSnapshot;
use Illuminate\Console\Command;

/** Relevé du stock de tâches du jour (planifiée chaque soir ; relancée le même jour, elle remplace le relevé). */
class TakeSnapshot extends Command
{
    protected $signature = 'stats:releve';

    protected $description = 'Relève le nombre de tâches ouvertes, en retard, dans l\'Inbox, à planifier et promises';

    public function handle(): int
    {
        $snapshot = TaskSnapshot::take();
        $this->info('Relevé du '.$snapshot->day.' : '.$snapshot->open.' ouverte(s), '.$snapshot->late.' en retard.');

        return self::SUCCESS;
    }
}
