<?php

namespace App\Mcp\Tools;

use App\Models\TimeEntry;
use App\Support\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Fiche d\'une tâche')]
#[Description('Détail d\'une tâche de GAP : projet, résumé, type, dates, lead time, créneau dans l\'agenda et dernières saisies de temps.')]
#[IsReadOnly]
#[IsIdempotent]
class FicheTacheTool extends GapTool
{
    protected string $name = 'fiche_tache';

    public function schema(JsonSchema $schema): array
    {
        return ['tache_id' => $schema->integer()->description('Numéro de la tâche.')->required()];
    }

    public function handle(Request $request): Response
    {
        $task = $this->findTask($request);
        if ($task instanceof Response) {
            return $task;
        }

        $task->load(['client', 'project.objective', 'objective', 'type'])->loadSum('timeEntries', 'minutes');
        $entries = $task->timeEntries()->finished()->latest('started_at')->limit(10)->get();

        return self::json(self::task($task, full: true) + [
            'saisies_de_temps' => $entries->map(fn (TimeEntry $e) => array_filter([
                'le' => self::date($e->started_at),
                'duree' => Duration::format($e->minutes),
                'facturable' => $e->billable,
                'note' => $e->note,
            ], fn ($v) => $v !== null))->all(),
        ]);
    }
}
