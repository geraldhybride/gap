<?php

namespace App\Filament\Resources\AgentReports\Pages;

use App\Filament\Resources\AgentReports\AgentReportResource;
use Filament\Resources\Pages\ManageRecords;

class ManageAgentReports extends ManageRecords
{
    protected static string $resource = AgentReportResource::class;

    protected static ?string $title = 'Comptes rendus des agents';
}
