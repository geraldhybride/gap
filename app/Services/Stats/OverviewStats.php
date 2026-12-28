<?php

namespace App\Services\Stats;

use App\Filament\Pages\Stats\StatsCommitments;
use Carbon\CarbonImmutable;

/**
 * Statistiques › Vue d'ensemble (0.17.0) : les chiffres clés des autres onglets, repris tels quels (un même chiffre est
 * identique partout).
 */
class OverviewStats extends Report
{
    private function tasks(): TaskStats
    {
        return once(fn () => new TaskStats($this->period));
    }

    private function time(): WorkTimeStats
    {
        return once(fn () => new WorkTimeStats($this->period));
    }

    public function since(): ?CarbonImmutable
    {
        return self::day($this->tasks()->since(), $this->time()->since());
    }

    public function notice(): ?string
    {
        return $this->time()->notice() === null ? null : 'Temps saisi. '.$this->time()->notice();
    }

    private function keptKpi(): array
    {
        return ['url' => StatsCommitments::getUrl()] + (new CommitmentStats($this->period))->keptKpi();
    }

    public function kpis(): array
    {
        return [
            $this->time()->timeKpi(),
            $this->time()->billableKpi(),
            $this->tasks()->createdKpi(),
            $this->tasks()->doneKpi(),
            $this->tasks()->leadKpi(),
            $this->keptKpi(),
            $this->tasks()->lateKpi(),
            $this->tasks()->inboxKpi(),
        ];
    }

    public function blocks(): array
    {
        return [$this->time()->timeBlock(), $this->tasks()->flowBlock()];
    }
}
