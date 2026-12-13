<?php

namespace App\Mcp\Tools;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Services\Calendar\CalendarSettings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/** Champs communs à « creer_tache » et « modifier_tache » : schéma et lecture des paramètres. */
trait WritesTask
{
    protected function taskFields(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()->description('Nom du client (HC ou Nematis pour l\'interne).'),
            'client_id' => $schema->integer()->description('Numéro du client (prioritaire sur « client »).'),
            'echeance' => $schema->string()->description('Échéance : AAAA-MM-JJ, JJ/MM/AAAA, « aujourd\'hui » ou « demain ». Chaîne vide = retirer l\'échéance.'),
            'heure' => $schema->string()->description('Heure de l\'échéance, HH:MM. Chaîne vide = retirer l\'heure.'),
            'suivi' => $schema->string()->enum(self::tracks())->description('inbox (à trier), to_plan (à planifier), waiting (en attente), in_production (en production).'),
            'etat' => $schema->string()->enum(self::states())->description('urgent, not_started (pas commencé), waiting (en attente), in_progress (en cours), done (terminé), archived (archivé).'),
            'resume' => $schema->string()->description('Résumé ou notes de la tâche.'),
            'creneau' => $schema->boolean()->description('Vrai = poser un créneau dans Google Agenda à l\'heure de l\'échéance (échéance et heure nécessaires) ; faux = le retirer.'),
            'duree_creneau' => $schema->integer()->description('Durée du créneau en minutes (60 par défaut).'),
            'agent' => $schema->string()->description('Nom de l\'agent ou de la tâche planifiée qui écrit (noté au journal de GAP). Vide = « Claude ».'),
        ];
    }

    /**
     * Changements demandés (seulement les paramètres présents), ou une erreur.
     *
     * @return array<string, mixed>|Response
     */
    protected function taskChanges(Request $request): array|Response
    {
        $all = $request->all();
        $changes = [];

        if (array_key_exists('nom', $all)) {
            $name = trim((string) $all['nom']);
            if ($name === '') {
                return Response::error('Le nom de la tâche ne peut pas être vide.');
            }
            $changes['name'] = mb_substr($name, 0, 500);
        }

        if (array_key_exists('client_id', $all) || array_key_exists('client', $all)) {
            $client = $this->findClient($request, required: false);
            if ($client instanceof Response) {
                return $client;
            }
            $changes['client_id'] = $client instanceof Client ? $client->id : null;
        }

        if (array_key_exists('echeance', $all)) {
            $date = self::parseDate($all['echeance']);
            if ($date === false) {
                return Response::error('Échéance illisible : utilisez AAAA-MM-JJ, JJ/MM/AAAA, « aujourd\'hui » ou « demain ».');
            }
            $changes['due_on'] = $date?->toDateString();
        }

        if (array_key_exists('heure', $all)) {
            $time = self::parseTime($all['heure']);
            if ($time === false) {
                return Response::error('Heure illisible : utilisez HH:MM.');
            }
            $changes['due_time'] = $time;
        }

        if (array_key_exists('suivi', $all)) {
            $track = TaskTrack::tryFrom((string) $all['suivi']);
            if (! $track) {
                return Response::error('Suivi inconnu. '.self::enumHelp());
            }
            $changes['track'] = $track;
        }

        if (array_key_exists('etat', $all)) {
            $state = TaskState::tryFrom((string) $all['etat']);
            if (! $state) {
                return Response::error('État inconnu. '.self::enumHelp());
            }
            $changes['state'] = $state;
        }

        if (array_key_exists('resume', $all)) {
            $changes['summary'] = trim((string) $all['resume']) ?: null;
        }

        if (array_key_exists('creneau', $all)) {
            if ($all['creneau'] && ! CalendarSettings::connected()) {
                return Response::error('Google Agenda n\'est pas connecté à GAP : pas de créneau possible.');
            }
            $changes['calendar_wanted'] = (bool) $all['creneau'];
        }

        if (array_key_exists('duree_creneau', $all)) {
            $minutes = (int) $all['duree_creneau'];
            if ($minutes < 5 || $minutes > 1440) {
                return Response::error('Durée du créneau : de 5 à 1 440 minutes.');
            }
            $changes['calendar_minutes'] = $minutes;
        }

        return $changes;
    }

    /** Un créneau demande une échéance avec une heure. */
    protected static function slotError(array $values): ?Response
    {
        return ! empty($values['calendar_wanted']) && (empty($values['due_on']) || empty($values['due_time']))
            ? Response::error('Un créneau dans l\'agenda demande une échéance et une heure.')
            : null;
    }

    /** Paramètres envoyés, pour le journal (sans l'agent). */
    protected static function loggedArguments(Request $request): array
    {
        return collect($request->all())->except('agent')->all();
    }
}
