<?php

namespace App\Mcp\Tools;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Models\Objective;
use App\Models\Project;
use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use BackedEnum;
use DateTimeInterface;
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
            'projet_id' => $schema->integer()->description('Numéro du projet (donné par « lister_projets »), du même client que la tâche. 0 = retirer la tâche de son projet. Changer de client retire aussi la tâche de son projet.'),
            'objectif_id' => $schema->integer()->description('Numéro de l\'objectif (donné par « lister_objectifs »). 0 = retirer. Inutile si le projet de la tâche a déjà un objectif : elle le suit.'),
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
    protected function taskChanges(Request $request, ?Task $task = null): array|Response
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

        // Projet (0.13.1) : du même client que la tâche (le modèle l'écarterait sans rien dire).
        if (array_key_exists('projet_id', $all)) {
            $project = (int) $all['projet_id'] ? Project::query()->with('client')->find((int) $all['projet_id']) : null;
            if ((int) $all['projet_id'] && ! $project) {
                return Response::error('Aucun projet n° '.$all['projet_id'].'. Utilisez « lister_projets » pour les voir.');
            }
            $clientId = array_key_exists('client_id', $changes) ? $changes['client_id'] : $task?->client_id;
            if ($project && $clientId && $clientId !== $project->client_id) {
                return Response::error('Le projet « '.$project->name.' » est celui du client « '.$project->client->name.' », pas du client de la tâche.');
            }
            $changes['project_id'] = $project?->id;
        }

        // Objectif (0.16.1) : celui du projet l'emporte, en poser un autre sur la tâche n'aurait aucun effet.
        if (array_key_exists('objectif_id', $all)) {
            $objective = (int) $all['objectif_id'] ? Objective::query()->find((int) $all['objectif_id']) : null;
            if ((int) $all['objectif_id'] && ! $objective) {
                return Response::error('Aucun objectif n° '.$all['objectif_id'].'. Utilisez « lister_objectifs » pour les voir.');
            }
            $projectId = array_key_exists('project_id', $changes) ? $changes['project_id'] : $task?->project_id;
            $ofProject = $projectId ? Project::query()->with('objective')->find($projectId)?->objective : null;
            if ($ofProject && $ofProject->id !== $objective?->id) {
                return Response::error('La tâche suit l\'objectif de son projet (« '.$ofProject->name.' ») : changez celui du projet dans GAP, ou retirez la tâche du projet.');
            }
            $changes['objective_id'] = $ofProject ? null : $objective?->id;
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

    /**
     * Anciennes valeurs des champs qui changent, pour le journal (0.21.1) : « avant : echeance » => « 2026-12-24 ».
     *
     * @param  array<string, mixed>  $changes
     */
    protected static function previousValues(Task $task, array $changes): array
    {
        $names = ['name' => 'nom', 'project_id' => 'projet_id', 'objective_id' => 'objectif_id', 'due_on' => 'echeance', 'due_time' => 'heure',
            'track' => 'suivi', 'state' => 'etat', 'summary' => 'resume', 'calendar_wanted' => 'creneau', 'calendar_minutes' => 'duree_creneau'];

        return collect($changes)->mapWithKeys(function ($new, string $field) use ($task, $names) {
            $old = $task->{$field};

            return ['avant : '.($names[$field] ?? $field) => match (true) {
                $old instanceof BackedEnum => $old->value,
                $old instanceof DateTimeInterface => $old->format('Y-m-d'),
                default => $old,
            }];
        })->all();
    }
}
