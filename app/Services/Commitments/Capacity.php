<?php

namespace App\Services\Commitments;

use App\Models\AppSetting;
use Illuminate\Support\Str;

/**
 * Temps disponible pour les engagements, réglé dans Réglages › Tâches. Méthode du 23/12/2026 (demande de Gérald) :
 * une journée de travail (8 h) moins un temps réservé (2 h : lire et classer les demandes des clients, gérer la
 * production, échanger avec les collègues) ; tout le reste est modulable. Les rendez-vous de l'agenda s'enlèvent en
 * plus, sauf ceux compris dans le temps réservé, reconnus par leur titre (réunion de production « Point Kanban HC »).
 * Un événement « journée entière » dont le titre contient « Congés Gérald » est une absence : aucun temps disponible.
 * Remplace la part de production (30 %) et la marge (30 %) de la 0.12.0, soit 6 h par jour au lieu de 1 h 40.
 */
final class Capacity
{
    public const DEFAULTS = ['hours_per_day' => 8.0, 'reserved_hours' => 2.0, 'reserved_meetings' => ['Point Kanban HC'], 'absences' => ['Congés Gérald']];

    public const SETTING = 'commitments.capacity';

    /** @return array{hours_per_day: float, reserved_hours: float, reserved_meetings: list<string>, absences: list<string>} */
    public static function settings(): array
    {
        $saved = AppSetting::get(self::SETTING, []);
        $saved = is_array($saved) ? $saved : [];

        return [
            'hours_per_day' => (float) ($saved['hours_per_day'] ?? self::DEFAULTS['hours_per_day']),
            'reserved_hours' => (float) ($saved['reserved_hours'] ?? self::DEFAULTS['reserved_hours']),
            'reserved_meetings' => array_values((array) ($saved['reserved_meetings'] ?? self::DEFAULTS['reserved_meetings'])),
            'absences' => array_values((array) ($saved['absences'] ?? self::DEFAULTS['absences'])),
        ];
    }

    /**
     * @param  list<string>  $reservedMeetings  titres des rendez-vous compris dans le temps réservé
     * @param  list<string>  $absences  textes qui signalent une absence dans le titre d'une journée entière
     */
    public static function save(float $hoursPerDay, float $reservedHours, array $reservedMeetings = self::DEFAULTS['reserved_meetings'], array $absences = self::DEFAULTS['absences']): void
    {
        $clean = fn (array $titles) => array_values(array_unique(array_filter(array_map('trim', $titles), fn (string $t) => $t !== '')));
        $hoursPerDay = max(1.0, min(14.0, $hoursPerDay));
        AppSetting::put(self::SETTING, [
            'hours_per_day' => $hoursPerDay,
            'reserved_hours' => max(0.0, min($hoursPerDay, $reservedHours)),
            'reserved_meetings' => $clean($reservedMeetings),
            'absences' => $clean($absences),
        ]);
        CommitmentPlanner::forget();
    }

    /** Minutes réservées chaque jour (demandes, production, collègues). */
    public static function reservedMinutes(): int
    {
        return (int) round(self::settings()['reserved_hours'] * 60);
    }

    /** Rendez-vous compris dans le temps réservé : même titre, sans tenir compte des majuscules. */
    public static function isReservedMeeting(?string $title): bool
    {
        $title = mb_strtolower(trim((string) $title));

        return $title !== '' && in_array($title, array_map(mb_strtolower(...), self::settings()['reserved_meetings']), true);
    }

    /** Absence : le titre contient un des textes réglés, sans tenir compte des majuscules ni des accents. */
    public static function isAbsence(?string $title): bool
    {
        $fold = fn (?string $t) => mb_strtolower(Str::ascii((string) $t));

        return Str::contains($fold($title), array_map($fold, self::settings()['absences']));
    }

    /** Minutes disponibles d'un jour ouvré sans rendez-vous. */
    public static function dailyMinutes(): int
    {
        return self::dayMinutes(0);
    }

    /** Minutes disponibles d'un jour ouvré qui a $meetingMinutes de rendez-vous. */
    public static function dayMinutes(int $meetingMinutes): int
    {
        return max(0, (int) round(self::settings()['hours_per_day'] * 60) - self::reservedMinutes() - $meetingMinutes);
    }
}
