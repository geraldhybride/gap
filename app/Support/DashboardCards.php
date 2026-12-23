<?php

namespace App\Support;

use App\Models\User;
use App\Services\Calendar\CalendarSettings;

/**
 * Cartes de l'accueil (0.7.6, repris de Hybride Manager) : catalogue, disposition par défaut et disposition choisie
 * (users.preferences « dashboard.cards » = cartes affichées, dans l'ordre ; absente = disposition par défaut).
 * Une carte = une entrée ici + une vue resources/views/filament/pages/dashboard/<clé>.blade.php.
 */
class DashboardCards
{
    public const PREFERENCE = 'dashboard.cards';

    /** clé => [libellé, description, colonnes sur 4, thème]. */
    public const CARDS = [
        'commitments' => ['Engagements', 'Dates promises aux clients, charge face à la capacité, alertes', 4, 'Tâches'],
        'kpis' => ['Chiffres du jour', 'Temps du jour et de la semaine, tâches du jour, en retard, Inbox', 4, 'Tâches'],
        'focus' => ['À faire aujourd\'hui', 'Tâches du jour et en retard', 2, 'Tâches'],
        'upcoming' => ['7 prochains jours', 'Échéances à venir', 2, 'Tâches'],
        'inbox' => ['Inbox à trier', 'Dernières tâches arrivées, sans suivi décidé', 2, 'Tâches'],
        'urgent' => ['Urgentes', 'Tâches à l\'état « Urgent »', 2, 'Tâches'],
        'waiting' => ['En attente', 'Tâches en attente d\'un retour (état ou suivi)', 2, 'Tâches'],
        'objectives' => ['Objectifs en cours', 'Avancement, temps de la semaine, objectifs sans activité depuis 14 jours', 2, 'Tâches'],
        'time_clients' => ['Temps de la semaine par client', 'Les 5 clients les plus suivis, part facturable', 2, 'Temps'],
        'time_month' => ['Temps du mois et de l\'année', 'Totaux et part facturable', 2, 'Temps'],
        'done' => ['Terminées cette semaine', 'Nombre, lead time moyen, ratio touch time / lead time', 2, 'Temps'],
        'favorite_notes' => ['Notes favorites', 'Notes mises en favori, pour les ouvrir en un clic', 2, 'Notes'],
        'agenda' => ['Agenda du jour', 'Rendez-vous de Google Agenda', 2, 'Agenda et agents'],
        'agents' => ['Agents', 'Prochain lancement, derniers comptes rendus', 2, 'Agenda et agents'],
        'requests' => ['Idées à trier', 'Demandes de fonctionnalités pour GAP pas encore traitées', 2, 'Agenda et agents'],
    ];

    /**
     * Cartes toujours affichées en tête, hors personnalisation (0.12.0 : les engagements sont l'élément primordial des
     * tâches, décision du 21/12/2026).
     */
    public const PINNED = ['commitments'];

    /** Disposition par défaut (les autres cartes restent dans la réserve). */
    public const DEFAULT = ['kpis', 'focus', 'agenda', 'upcoming', 'inbox', 'objectives', 'favorite_notes', 'time_clients', 'done', 'agents', 'requests'];

    public static function label(string $key): string
    {
        return self::CARDS[$key][0];
    }

    public static function description(string $key): string
    {
        return self::CARDS[$key][1];
    }

    public static function columns(string $key): int
    {
        return self::CARDS[$key][2];
    }

    public static function group(string $key): string
    {
        return self::CARDS[$key][3];
    }

    /** @return list<string> */
    public static function groups(): array
    {
        return array_values(array_unique(array_column(self::CARDS, 3)));
    }

    public static function spanClass(string $key): string
    {
        return match (self::columns($key)) {
            4 => 'lb-span-4',
            2 => 'lb-span-2',
            default => '',
        };
    }

    /** Carte utilisable maintenant (l'agenda demande Google Agenda connecté). */
    public static function available(string $key): bool
    {
        return $key !== 'agenda' || CalendarSettings::connected();
    }

    /**
     * Cartes choisies, dans l'ordre (clés inconnues ou en double retirées).
     *
     * @return list<string>
     */
    public static function chosen(?User $user): array
    {
        $saved = $user?->preference(self::PREFERENCE);

        return self::clean(is_array($saved) ? $saved : self::DEFAULT);
    }

    /** @return list<string> */
    public static function visible(?User $user): array
    {
        return [...self::PINNED, ...array_values(array_filter(self::chosen($user), fn (string $key) => self::available($key)))];
    }

    public static function hasPersonalLayout(?User $user): bool
    {
        return is_array($user?->preference(self::PREFERENCE));
    }

    /** @param  list<string>|null  $keys  null = revenir à la disposition par défaut */
    public static function save(User $user, ?array $keys): void
    {
        $user->rememberPreference(self::PREFERENCE, $keys === null ? null : self::clean($keys));
    }

    /** @return list<string> */
    public static function clean(array $keys): array
    {
        return array_values(array_unique(array_filter($keys, fn ($key) => is_string($key) && isset(self::CARDS[$key]) && ! in_array($key, self::PINNED, true))));
    }
}
