<?php

namespace App\Console\Commands;

use App\Services\Push\Reminders;
use Illuminate\Console\Command;

/** Rappels sur les appareils abonnés (0.7.0) : échéance proche, tâches en retard le matin, chrono oublié. */
class SendNotifications extends Command
{
    protected $signature = 'notifications:envoyer';

    protected $description = 'Envoie les rappels de GAP (échéance proche, retard, chrono oublié) aux appareils abonnés';

    public function handle(Reminders $reminders): int
    {
        $this->line($reminders->run().' notification(s) envoyée(s).');

        return self::SUCCESS;
    }
}
