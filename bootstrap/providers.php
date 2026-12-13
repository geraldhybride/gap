<?php

use App\Providers\AppServiceProvider;
use App\Providers\ClaudeConnectorServiceProvider;
use App\Providers\Filament\GapPanelProvider;

return [
    AppServiceProvider::class,
    ClaudeConnectorServiceProvider::class,
    GapPanelProvider::class,
];
