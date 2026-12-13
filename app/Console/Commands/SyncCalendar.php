<?php

namespace App\Console\Commands;

use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use Illuminate\Console\Command;
use Throwable;

/**
 * Relit Google Agenda et renouvelle le canal de notifications (planifiée toutes les 15 minutes, en secours des
 * notifications de Google).
 */
class SyncCalendar extends Command
{
    protected $signature = 'agenda:sync {--canal : rouvrir le canal de notifications même s\'il est encore valable}';

    protected $description = 'Synchronise Google Agenda (rendez-vous et créneaux des tâches)';

    public function handle(CalendarSync $sync): int
    {
        if (! CalendarSettings::connected()) {
            $this->line('Google Agenda n\'est pas connecté.');

            return self::SUCCESS;
        }

        try {
            if (! $sync->ensureChannel((bool) $this->option('canal'))) {
                $this->line('Pas de canal de notifications (adresse non publique) : relecture planifiée seulement.');
            }
        } catch (Throwable $e) {
            $this->warn('Canal de notifications : '.$e->getMessage());
        }

        try {
            $r = $sync->pull();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$r['events']} rendez-vous, {$r['moved']} tâche(s) déplacée(s), {$r['unlinked']} créneau(x) retiré(s).");

        return self::SUCCESS;
    }
}
