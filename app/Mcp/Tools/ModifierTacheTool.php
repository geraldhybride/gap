<?php

namespace App\Mcp\Tools;

use App\Enums\TaskState;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Modifier une tâche')]
#[Description('Modifie une tâche de GAP : seuls les paramètres donnés changent (nom, client, projet, objectif, échéance, heure, suivi, état, résumé, créneau). Pour terminer une tâche : etat = done. L\'écriture est notée au journal de GAP avec l\'agent.')]
class ModifierTacheTool extends GapTool
{
    use WritesTask;

    protected string $name = 'modifier_tache';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tache_id' => $schema->integer()->description('Numéro de la tâche (donné par « lister_taches »).')->required(),
            'nom' => $schema->string()->description('Nouveau nom.'),
        ] + $this->taskFields($schema);
    }

    public function handle(Request $request): Response
    {
        $task = $this->findTask($request);
        if ($task instanceof Response) {
            return $task;
        }

        $changes = $this->taskChanges($request, $task);
        if ($changes instanceof Response) {
            return $changes;
        }
        if ($changes === []) {
            return Response::error('Rien à modifier : donnez au moins un champ (nom, client, projet_id, objectif_id, echeance, heure, suivi, etat, resume, creneau).');
        }

        $after = $changes + [
            'calendar_wanted' => $task->calendar_wanted,
            'due_on' => $task->due_on?->toDateString(),
            'due_time' => $task->due_time,
        ];
        if ($error = self::slotError($after)) {
            return $error;
        }

        $before = $task->name;
        $previous = self::previousValues($task, $changes);
        $task->update($changes);
        $task->load(['client', 'project.objective', 'objective', 'type'])->loadSum('timeEntries', 'minutes');

        $what = ($changes['state'] ?? null) === TaskState::Done ? 'Tâche terminée : ' : 'Tâche modifiée : ';
        $this->record($request, 'task_updated', $task, $what.$before, self::loggedArguments($request) + $previous);

        return self::json(['resultat' => trim($what, ' :').'.'] + self::task($task));
    }
}
