<?php

namespace App\Support;

/** Durées en minutes : affichage (« 1 h 05 », « 45 min », « 3 j 4 h ») et lecture d'une saisie (« 1h30 », « 1:30 », « 90 »). */
final class Duration
{
    /** Touch time : heures et minutes. */
    public static function format(?int $minutes, string $empty = '—'): string
    {
        if ($minutes === null) {
            return $empty;
        }
        if ($minutes < 60) {
            return $minutes.' min';
        }

        return intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Lead time : jours et heures au-delà d'un jour. */
    public static function long(?int $minutes, string $empty = '—'): string
    {
        if ($minutes === null) {
            return $empty;
        }
        if ($minutes < 1440) {
            return self::format($minutes);
        }
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);

        return $days.' j'.($hours && $days < 10 ? ' '.$hours.' h' : '');
    }

    /** « 1h30 », « 1 h 30 », « 1:30 », « 1,5 h », « 90 », « 90 min », « 2h » → minutes ; null si illisible. */
    public static function parse(?string $text): ?int
    {
        $text = mb_strtolower(trim((string) $text));
        $text = str_replace([' ', 'mn', 'min', 'minutes'], ['', '', '', ''], $text);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(\d+)[h:](\d{1,2})?$/', $text, $m)) {
            return (int) $m[1] * 60 + (int) ($m[2] ?? 0);
        }
        if (preg_match('/^(\d+(?:[.,]\d+)?)h$/', $text, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 60);
        }
        if (preg_match('/^\d+$/', $text)) {
            return (int) $text;
        }

        return null;
    }
}
