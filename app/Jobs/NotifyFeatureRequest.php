<?php

namespace App\Jobs;

use App\Models\FeatureRequest;
use App\Services\Push\Reminders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Notification « Idée de Claude » (0.8.12), par la file d'attente : le dépôt par le connecteur reste rapide. */
class NotifyFeatureRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $requestId) {}

    public function handle(Reminders $reminders): void
    {
        $request = FeatureRequest::query()->find($this->requestId);
        $request && $reminders->request($request);
    }
}
