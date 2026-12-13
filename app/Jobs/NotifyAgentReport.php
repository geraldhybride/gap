<?php

namespace App\Jobs;

use App\Models\AgentReport;
use App\Services\Push\Reminders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Notification « Compte rendu d'agent » (0.7.0), par la file d'attente : le dépôt par le connecteur reste rapide. */
class NotifyAgentReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $reportId) {}

    public function handle(Reminders $reminders): void
    {
        $report = AgentReport::query()->find($this->reportId);
        $report && $reminders->report($report);
    }
}
