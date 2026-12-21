<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Jours fériés en France métropolitaine (0.12.0) : sans capacité de production pour les engagements. Pâques par
 * l'algorithme de Meeus/Jones/Butcher (aucune extension PHP requise).
 */
final class FrenchHolidays
{
    /** @var array<int, list<string>> AAAA-MM-JJ par année */
    private static array $cache = [];

    public static function isHoliday(CarbonImmutable $day): bool
    {
        return in_array($day->toDateString(), self::of($day->year), true);
    }

    /** @return list<string> */
    public static function of(int $year): array
    {
        if (isset(self::$cache[$year])) {
            return self::$cache[$year];
        }

        $easter = self::easter($year);
        $fixed = ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25'];

        return self::$cache[$year] = [
            ...array_map(fn (string $md) => $year.'-'.$md, $fixed),
            $easter->addDay()->toDateString(),   // lundi de Pâques
            $easter->addDays(39)->toDateString(), // Ascension
            $easter->addDays(50)->toDateString(), // lundi de Pentecôte
        ];
    }

    public static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
