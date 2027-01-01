<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Task;
use App\Services\Time\TimeTracker;
use App\Support\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Saisir du temps')]
#[Description('Ajoute du temps passé sur une tâche, ou pour un client sans tâche. Facturable par défaut, sauf pour les clients internes (HC, Nematis). L\'écriture est notée au journal de GAP avec l\'agent.')]
class SaisirTempsTool extends GapTool
{
    protected string $name = 'saisir_temps';

    public function schema(JsonSchema $schema): array
    {
        return [
            'duree' => $schema->string()->description('Durée : « 1h30 », « 45 » (minutes), « 2:15 », « 1,5h ».')->required(),
            'tache_id' => $schema->integer()->description('Numéro de la tâche (ou bien un client).'),
            'client' => $schema->string()->description('Nom du client, pour du temps sans tâche.'),
            'client_id' => $schema->integer()->description('Numéro du client, pour du temps sans tâche.'),
            'date' => $schema->string()->description('Jour, AAAA-MM-JJ ou JJ/MM/AAAA (aujourd\'hui par défaut).'),
            'heure_debut' => $schema->string()->description('Heure de début, HH:MM (facultatif).'),
            'facturable' => $schema->boolean()->description('Facturable ou non (par défaut selon le client).'),
            'note' => $schema->string()->description('Ce qui a été fait (facultatif).'),
            'agent' => $schema->string()->description('Nom de l\'agent qui écrit (noté au journal). Vide = « Claude ».'),
        ];
    }

    public function handle(Request $request): Response
    {
        $minutes = Duration::parse((string) $request->get('duree'));
        if (! $minutes || $minutes > 24 * 60) {
            return Response::error('Durée illisible ou trop longue : par exemple « 1h30 », « 45 » ou « 2:15 ».');
        }

        $task = null;
        $client = null;
        if ($request->get('tache_id') !== null) {
            $task = $this->findTask($request);
            if ($task instanceof Response) {
                return $task;
            }
        } else {
            $client = $this->findClient($request);
            if ($client instanceof Response) {
                return $client;
            }
        }

        $day = self::parseDate($request->get('date'));
        $start = self::parseTime($request->get('heure_debut'));
        if ($day === false || $start === false) {
            return Response::error('Date ou heure illisible : AAAA-MM-JJ (ou JJ/MM/AAAA) et HH:MM.');
        }
        if ($day && $day->isAfter(today())) {
            return Response::error('Le temps se saisit pour aujourd\'hui ou un jour passé, pas pour une date à venir.');
        }

        $billable = $request->get('facturable');
        $entry = app(TimeTracker::class)->log(
            $task instanceof Task ? $task : null,
            $client instanceof Client ? $client : null,
            $day ?? today()->toImmutable(),
            $minutes,
            $billable === null ? null : (bool) $billable,
            trim((string) $request->get('note', '')) ?: null,
            $start ?: null,
        );
        $entry->load(['task', 'client']);

        $label = Duration::format($minutes).' sur '.($entry->task?->name ?? $entry->client?->name ?? 'sans client');
        $this->record($request, 'time_logged', $entry, 'Temps saisi : '.$label, collect($request->all())->except('agent')->all());

        return self::json(array_filter([
            'resultat' => 'Temps saisi.',
            'duree' => Duration::format($minutes),
            'le' => self::date($entry->started_at),
            'tache' => $entry->task?->name,
            'client' => $entry->client?->name,
            'facturable' => $entry->billable,
            'temps_total_de_la_tache' => $entry->task ? Duration::format($entry->task->touchMinutes()) : null,
        ], fn ($v) => $v !== null));
    }
}
