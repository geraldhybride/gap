<?php

namespace App\Mcp\Tools;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Lister les tâches')]
#[Description('Tâches de GAP : du jour, en retard, de la semaine, toutes les ouvertes ou les terminées récemment, pour tous les clients ou un seul. Renvoie pour chacune son numéro (tache_id), son client, son état, son suivi, son échéance et le temps passé.')]
#[IsReadOnly]
#[IsIdempotent]
class ListerTachesTool extends GapTool
{
    protected string $name = 'lister_taches';

    public function schema(JsonSchema $schema): array
    {
        return [
            'vue' => $schema->string()->enum(['aujourdhui', 'retard', 'semaine', 'ouvertes', 'terminees'])
                ->description('aujourdhui = échéance aujourd\'hui ; retard = échéance dépassée ; semaine = échéance dans la semaine en cours ; ouvertes = toutes les tâches à faire (par défaut) ; terminees = terminées depuis 30 jours.'),
            'client' => $schema->string()->description('Nom du client (facultatif).'),
            'client_id' => $schema->integer()->description('Numéro du client (facultatif, prioritaire sur « client »).'),
            'projet_id' => $schema->integer()->description('Tâches d\'un seul projet (facultatif ; numéro donné par « lister_projets »).'),
            'objectif_id' => $schema->integer()->description('Tâches d\'un seul objectif, projets compris (facultatif ; numéro donné par « lister_objectifs »).'),
            'suivi' => $schema->string()->enum(self::tracks())->description('Filtre sur le suivi (facultatif) : inbox, to_plan (à planifier), waiting (en attente), in_production (en production).'),
            'texte' => $schema->string()->description('Mot à chercher dans le nom de la tâche (facultatif).'),
            'limite' => $schema->integer()->description('Nombre maximum de tâches (30 par défaut, 100 au plus).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $view = (string) ($request->get('vue') ?: 'ouvertes');
        $today = CarbonImmutable::today();
        $query = Task::query()->with(['client', 'project.objective', 'objective', 'type'])->withSum('timeEntries', 'minutes');

        $client = $this->findClient($request, required: false);
        if ($client instanceof Response) {
            return $client;
        }
        if ($client instanceof Client) {
            $query->where('client_id', $client->id);
        }

        if (is_numeric($projectId = $request->get('projet_id'))) {
            $query->where('project_id', (int) $projectId);
        }

        if (is_numeric($objectiveId = $request->get('objectif_id'))) {
            $query->forObjective((int) $objectiveId);
        }

        match ($view) {
            'aujourdhui' => $query->open()->whereDate('due_on', $today),
            'retard' => $query->open()->whereDate('due_on', '<', $today),
            'semaine' => $query->open()->whereDate('due_on', '>=', $today->startOfWeek())->whereDate('due_on', '<=', $today->endOfWeek()),
            'terminees' => $query->where('state', TaskState::Done)->where('closed_at', '>=', $today->subDays(30)),
            default => $query->open(),
        };

        if ($track = TaskTrack::tryFrom((string) $request->get('suivi'))) {
            $query->where('track', $track);
        }
        if (($text = trim((string) $request->get('texte', ''))) !== '') {
            $query->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $text).'%');
        }

        $view === 'terminees'
            ? $query->orderByDesc('closed_at')
            : $query->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('due_time')->orderBy('id');

        $total = (clone $query)->count();
        $limit = max(1, min(100, (int) ($request->get('limite') ?: 30)));
        $tasks = $query->limit($limit)->get();

        return self::json(array_filter([
            'vue' => $view,
            'client' => $client?->name,
            'aujourdhui' => self::date($today),
            'nombre' => $total,
            'affichees' => $tasks->count() < $total ? $tasks->count() : null,
            'taches' => $tasks->map(fn (Task $t) => self::task($t))->all(),
        ], fn ($v) => $v !== null));
    }
}
