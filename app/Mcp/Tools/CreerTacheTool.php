<?php

namespace App\Mcp\Tools;

use App\Enums\TaskTrack;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Créer une tâche')]
#[Description('Crée une tâche dans GAP, rangée par client et, au besoin, dans un projet (projet_id). Sans suivi précisé, elle arrive dans l\'Inbox. Peut poser un créneau dans Google Agenda. L\'écriture est notée au journal de GAP avec l\'agent.')]
class CreerTacheTool extends GapTool
{
    use WritesTask;

    protected string $name = 'creer_tache';

    public function schema(JsonSchema $schema): array
    {
        return ['nom' => $schema->string()->description('Nom de la tâche, court et concret.')->required()] + $this->taskFields($schema);
    }

    public function handle(Request $request): Response
    {
        if (trim((string) $request->get('nom', '')) === '') {
            return Response::error('Indiquez le nom de la tâche (« nom »).');
        }

        $changes = $this->taskChanges($request);
        if ($changes instanceof Response) {
            return $changes;
        }
        $changes += ['track' => TaskTrack::Inbox];
        if ($error = self::slotError($changes)) {
            return $error;
        }

        $task = Task::create($changes);
        $task->load(['client', 'project.objective', 'objective', 'type']);

        $this->record($request, 'task_created', $task, 'Tâche créée : '.$task->name, self::loggedArguments($request));

        return self::json(['resultat' => 'Tâche créée.'] + self::task($task));
    }
}
