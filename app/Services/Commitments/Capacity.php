<?php

namespace App\Services\Commitments;

use App\Models\AppSetting;

/**
 * Capacité de production pour les engagements (0.12.0), réglée dans Réglages › Tâches. Valeurs du 21/12/2026 :
 * 8 h de travail par jour, 30 % de production client (fourchette donnée : 30 à 50 %, le bas par prudence), 30 % de
 * marge pour l'imprévu et le support. Capacité d'un jour ouvré = heures × part de production × (1 − marge), soit
 * 8 h × 0,30 × 0,70 ≈ 1 h 40. Un jour chargé en rendez-vous ne garde, au plus, que ses heures libres moins la marge.
 */
final class Capacity
{
    public const DEFAULTS = ['hours_per_day' => 8.0, 'production_share' => 30, 'margin' => 30];

    public const SETTING = 'commitments.capacity';

    /** @return array{hours_per_day: float, production_share: int, margin: int} */
    public static function settings(): array
    {
        $saved = AppSetting::get(self::SETTING, []);
        $saved = is_array($saved) ? $saved : [];

        return [
            'hours_per_day' => (float) ($saved['hours_per_day'] ?? self::DEFAULTS['hours_per_day']),
            'production_share' => (int) ($saved['production_share'] ?? self::DEFAULTS['production_share']),
            'margin' => (int) ($saved['margin'] ?? self::DEFAULTS['margin']),
        ];
    }

    public static function save(float $hoursPerDay, int $productionShare, int $margin): void
    {
        AppSetting::put(self::SETTING, [
            'hours_per_day' => max(1.0, min(14.0, $hoursPerDay)),
            'production_share' => max(5, min(100, $productionShare)),
            'margin' => max(0, min(80, $margin)),
        ]);
        CommitmentPlanner::forget();
    }

    /** Minutes de travail d'une journée. */
    public static function workMinutes(): int
    {
        return (int) round(self::settings()['hours_per_day'] * 60);
    }

    /** Minutes de production client d'un jour ouvré sans rendez-vous. */
    public static function dailyMinutes(): int
    {
        $s = self::settings();

        return (int) floor($s['hours_per_day'] * 60 * $s['production_share'] / 100 * (100 - $s['margin']) / 100);
    }

    /** Capacité d'un jour ouvré qui a $meetingMinutes de rendez-vous : jamais plus que la capacité normale. */
    public static function dayMinutes(int $meetingMinutes): int
    {
        $free = max(0, self::workMinutes() - $meetingMinutes);

        return (int) min(self::dailyMinutes(), floor($free * (100 - self::settings()['margin']) / 100));
    }
}
