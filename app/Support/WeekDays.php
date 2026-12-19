<?php

namespace App\Support;

use App\Models\AppSetting;

/**
 * Jours de la vue Semaine des tâches (0.8.3) : du lundi au vendredi, plus le samedi et le dimanche si Gérald les
 * ajoute dans Réglages › Tâches (réglage « tasks.week_weekend », liste de « saturday » / « sunday »).
 */
final class WeekDays
{
    public const SETTING = 'tasks.week_weekend';

    /** Jour du week-end => [libellé, décalage depuis le lundi]. */
    public const WEEKEND = [
        'saturday' => ['Samedi', 5],
        'sunday' => ['Dimanche', 6],
    ];

    /** @return list<string> jours du week-end ajoutés */
    public static function weekend(): array
    {
        $days = AppSetting::get(self::SETTING, []);

        return array_values(array_intersect(array_keys(self::WEEKEND), is_array($days) ? $days : []));
    }

    public static function setWeekend(array $days): void
    {
        AppSetting::put(self::SETTING, array_values(array_intersect(array_keys(self::WEEKEND), $days)));
    }

    /** @return list<int> décalages depuis le lundi des jours affichés (0 à 4, puis 5 et 6 si ajoutés) */
    public static function offsets(): array
    {
        $offsets = [0, 1, 2, 3, 4];
        foreach (self::weekend() as $day) {
            $offsets[] = self::WEEKEND[$day][1];
        }
        sort($offsets);

        return $offsets;
    }
}
