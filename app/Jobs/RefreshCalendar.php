<?php

namespace App\Jobs;

use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Relit Google Agenda (notification de Google, bouton, connexion). Un seul en attente à la fois. */
class RefreshCalendar implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $uniqueFor = 120;

    public function handle(CalendarSync $sync): void
    {
        if (CalendarSettings::connected()) {
            $sync->pull();
        }
    }
}
